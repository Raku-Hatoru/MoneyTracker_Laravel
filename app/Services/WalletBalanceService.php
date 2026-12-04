<?php

namespace App\Services;

use App\Models\Tag;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class WalletBalanceService
{
    public function __construct(
        private readonly BudgetEvaluatorService $budgetEvaluator,
    ) {}

    /**
     * Create a transaction and atomically update affected wallet balances.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $tagNames
     */
    public function createTransaction(
        User $user,
        array $attributes,
        array $tagNames = [],
        ?UploadedFile $receiptFile = null,
    ): Transaction {
        return DB::transaction(function () use ($user, $attributes, $tagNames, $receiptFile): Transaction {
            $receiptPath = $receiptFile
                ? $receiptFile->store("receipts/{$user->id}", 'public')
                : ($attributes['receipt_path'] ?? null);

            $transaction = Transaction::create([
                'user_id' => $user->id,
                'wallet_id' => $attributes['wallet_id'],
                'destination_wallet_id' => $attributes['type'] === Transaction::TYPE_TRANSFER
                    ? ($attributes['destination_wallet_id'] ?? null)
                    : null,
                'category_id' => $attributes['type'] === Transaction::TYPE_TRANSFER
                    ? null
                    : ($attributes['category_id'] ?? null),
                'subcategory_id' => $attributes['type'] === Transaction::TYPE_TRANSFER
                    ? null
                    : ($attributes['subcategory_id'] ?? null),
                'type' => $attributes['type'],
                'amount' => (int) $attributes['amount'],
                'transaction_date' => $attributes['transaction_date'],
                'note' => $attributes['note'] ?? null,
                'receipt_path' => $receiptPath,
                'is_recurring_generated' => (bool) ($attributes['is_recurring_generated'] ?? false),
            ]);

            $this->syncTags($user, $transaction, $tagNames);
            $this->applyBalanceDelta($transaction, multiplier: 1);

            if ($transaction->type === Transaction::TYPE_EXPENSE && $transaction->category_id) {
                $this->budgetEvaluator->evaluateForExpense(
                    $user,
                    (int) $transaction->category_id,
                    (string) $transaction->transaction_date?->format('Y-m-d'),
                );
            }

            return $transaction->load(['wallet', 'destinationWallet', 'category', 'subcategory', 'tags']);
        });
    }

    /**
     * Update a transaction by reversing old balance effects and applying the new values atomically.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<string>|null  $tagNames
     */
    public function updateTransaction(
        User $user,
        Transaction $transaction,
        array $attributes,
        ?array $tagNames = null,
        ?UploadedFile $receiptFile = null,
        bool $removeReceipt = false,
    ): Transaction {
        return DB::transaction(function () use (
            $user,
            $transaction,
            $attributes,
            $tagNames,
            $receiptFile,
            $removeReceipt,
        ): Transaction {
            // Reverse the existing transaction's balance effect first
            $this->applyBalanceDelta($transaction, multiplier: -1);

            $receiptPath = $transaction->receipt_path;
            if ($removeReceipt && $receiptPath) {
                Storage::disk('public')->delete($receiptPath);
                $receiptPath = null;
            }
            if ($receiptFile) {
                if ($receiptPath) {
                    Storage::disk('public')->delete($receiptPath);
                }
                $receiptPath = $receiptFile->store("receipts/{$user->id}", 'public');
            }

            $type = $attributes['type'] ?? $transaction->type;

            $transaction->update([
                'wallet_id' => $attributes['wallet_id'] ?? $transaction->wallet_id,
                'destination_wallet_id' => $type === Transaction::TYPE_TRANSFER
                    ? ($attributes['destination_wallet_id'] ?? $transaction->destination_wallet_id)
                    : null,
                'category_id' => $type === Transaction::TYPE_TRANSFER
                    ? null
                    : ($attributes['category_id'] ?? $transaction->category_id),
                'subcategory_id' => $type === Transaction::TYPE_TRANSFER
                    ? null
                    : ($attributes['subcategory_id'] ?? null),
                'type' => $type,
                'amount' => (int) ($attributes['amount'] ?? $transaction->amount),
                'transaction_date' => $attributes['transaction_date'] ?? $transaction->transaction_date?->format('Y-m-d'),
                'note' => array_key_exists('note', $attributes) ? $attributes['note'] : $transaction->note,
                'receipt_path' => $receiptPath,
            ]);

            if ($tagNames !== null) {
                $this->syncTags($user, $transaction, $tagNames);
            }

            $transaction->refresh();
            $this->applyBalanceDelta($transaction, multiplier: 1);

            if ($transaction->type === Transaction::TYPE_EXPENSE && $transaction->category_id) {
                $this->budgetEvaluator->evaluateForExpense(
                    $user,
                    (int) $transaction->category_id,
                    (string) $transaction->transaction_date?->format('Y-m-d'),
                );
            }

            return $transaction->load(['wallet', 'destinationWallet', 'category', 'subcategory', 'tags']);
        });
    }

    /**
     * Delete a transaction and reverse its balance effects atomically.
     */
    public function deleteTransaction(Transaction $transaction): void
    {
        DB::transaction(function () use ($transaction): void {
            $this->applyBalanceDelta($transaction, multiplier: -1);

            if ($transaction->receipt_path) {
                Storage::disk('public')->delete($transaction->receipt_path);
            }

            $transaction->delete();
        });
    }

    /**
     * Update a wallet's initial balance (and adjust current balance by delta, or set directly).
     */
    public function updateWalletBalance(Wallet $wallet, int $initialBalance, ?int $currentBalance = null): Wallet
    {
        return DB::transaction(function () use ($wallet, $initialBalance, $currentBalance): Wallet {
            $locked = Wallet::whereKey($wallet->id)->lockForUpdate()->firstOrFail();
            $delta = $initialBalance - (int) $locked->initial_balance;

            $locked->initial_balance = $initialBalance;
            $locked->current_balance = $currentBalance ?? ((int) $locked->current_balance + $delta);
            $locked->save();

            return $locked;
        });
    }

    /**
     * Apply (+1) or reverse (-1) the wallet balance changes for a transaction.
     */
    private function applyBalanceDelta(Transaction $transaction, int $multiplier): void
    {
        $amount = (int) $transaction->amount * $multiplier;

        $walletIds = array_values(array_filter([
            $transaction->wallet_id,
            $transaction->destination_wallet_id,
        ]));
        sort($walletIds);

        $wallets = Wallet::whereIn('id', $walletIds)
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $source = $wallets->get($transaction->wallet_id);
        if (! $source) {
            return;
        }

        if ($transaction->type === Transaction::TYPE_INCOME) {
            $source->current_balance = (int) $source->current_balance + $amount;
            $source->save();

            return;
        }

        if ($transaction->type === Transaction::TYPE_EXPENSE) {
            $source->current_balance = (int) $source->current_balance - $amount;
            $source->save();

            return;
        }

        if ($transaction->type === Transaction::TYPE_TRANSFER) {
            $source->current_balance = (int) $source->current_balance - $amount;
            $source->save();

            $destination = $transaction->destination_wallet_id
                ? $wallets->get($transaction->destination_wallet_id)
                : null;
            if ($destination) {
                $destination->current_balance = (int) $destination->current_balance + $amount;
                $destination->save();
            }
        }
    }

    /**
     * @param  list<string>  $tagNames
     */
    private function syncTags(User $user, Transaction $transaction, array $tagNames): void
    {
        $tagIds = collect($tagNames)
            ->map(fn (string $name) => mb_strtolower(trim($name)))
            ->filter(fn (string $name) => $name !== '')
            ->unique()
            ->map(function (string $name) use ($user): int {
                return Tag::firstOrCreate([
                    'user_id' => $user->id,
                    'name' => $name,
                ])->id;
            })
            ->values()
            ->all();

        $transaction->tags()->sync($tagIds);
    }
}
