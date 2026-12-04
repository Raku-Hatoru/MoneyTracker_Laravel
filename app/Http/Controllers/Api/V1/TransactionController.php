<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTransactionRequest;
use App\Models\Transaction;
use App\Services\WalletBalanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    public function __construct(
        private readonly WalletBalanceService $balanceService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $baseQuery = Transaction::query()
            ->where('user_id', $user->id);

        $this->applyFilters($baseQuery, $request);

        // Compute aggregate totals excluding transfers per accounting rules
        $summaryRow = (clone $baseQuery)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS total_income,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS total_expense
            ")
            ->first();

        $totalIncome = (int) ($summaryRow?->total_income ?? 0);
        $totalExpense = (int) ($summaryRow?->total_expense ?? 0);

        $perPage = min(max((int) $request->query('per_page', 30), 1), 100);

        $paginator = (clone $baseQuery)
            ->with(['wallet', 'destinationWallet', 'category', 'subcategory', 'tags'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'summary' => [
                    'total_income' => $totalIncome,
                    'total_expense' => $totalExpense,
                    'net_cashflow' => $totalIncome - $totalExpense,
                ],
            ],
            'wallets' => $user->wallets()->get(),
        ]);
    }

    public function store(StoreTransactionRequest $request): JsonResponse
    {
        $user = $request->user();
        $transaction = $this->balanceService->createTransaction(
            user: $user,
            attributes: $request->validated(),
            tagNames: $request->parsedTags() ?? [],
            receiptFile: $request->file('receipt_image'),
        );

        return response()->json([
            'message' => 'Transaksi berhasil dicatat.',
            'data' => $transaction,
            'wallets' => $user->wallets()->get(),
        ], 201);
    }

    public function update(StoreTransactionRequest $request, Transaction $transaction): JsonResponse
    {
        abort_if($transaction->user_id !== $request->user()->id, 403);

        $user = $request->user();
        $updated = $this->balanceService->updateTransaction(
            user: $user,
            transaction: $transaction,
            attributes: $request->validated(),
            tagNames: $request->parsedTags(),
            receiptFile: $request->file('receipt_image'),
            removeReceipt: $request->boolean('remove_receipt'),
        );

        return response()->json([
            'message' => 'Transaksi berhasil diperbarui.',
            'data' => $updated,
            'wallets' => $user->wallets()->get(),
        ]);
    }

    public function destroy(Request $request, Transaction $transaction): JsonResponse
    {
        abort_if($transaction->user_id !== $request->user()->id, 403);

        $this->balanceService->deleteTransaction($transaction);

        return response()->json([
            'message' => 'Transaksi berhasil dihapus.',
            'wallets' => $request->user()->wallets()->get(),
        ]);
    }

    private function applyFilters(Builder $query, Request $request): void
    {
        if ($request->filled('search')) {
            $term = '%'.trim((string) $request->query('search')).'%';
            $query->where(function (Builder $q) use ($term): void {
                $q->where('note', 'like', $term)
                    ->orWhereHas('category', fn (Builder $c) => $c->where('name', 'like', $term))
                    ->orWhereHas('subcategory', fn (Builder $c) => $c->where('name', 'like', $term))
                    ->orWhereHas('tags', fn (Builder $t) => $t->where('name', 'like', $term));
            });
        }

        if ($request->filled('date_from')) {
            $query->whereDate('transaction_date', '>=', $request->query('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('transaction_date', '<=', $request->query('date_to'));
        }

        if ($request->filled('type') && in_array($request->query('type'), ['income', 'expense', 'transfer'], true)) {
            $query->where('type', $request->query('type'));
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', (int) $request->query('category_id'));
        }

        if ($request->filled('subcategory_id')) {
            $query->where('subcategory_id', (int) $request->query('subcategory_id'));
        }

        if ($request->filled('wallet_id')) {
            $walletId = (int) $request->query('wallet_id');
            $query->where(function (Builder $q) use ($walletId): void {
                $q->where('wallet_id', $walletId)
                    ->orWhere('destination_wallet_id', $walletId);
            });
        }

        if ($request->filled('min_amount')) {
            $query->where('amount', '>=', (int) $request->query('min_amount'));
        }

        if ($request->filled('max_amount')) {
            $query->where('amount', '<=', (int) $request->query('max_amount'));
        }

        if ($request->filled('tag')) {
            $tagFilter = mb_strtolower(trim((string) $request->query('tag')));
            $query->whereHas('tags', function (Builder $q) use ($tagFilter): void {
                if (ctype_digit($tagFilter)) {
                    $q->where('tags.id', (int) $tagFilter);
                } else {
                    $q->where('tags.name', $tagFilter);
                }
            });
        }
    }
}
