<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\Wallet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'in:income,expense,transfer'],
            'amount' => ['required', 'integer', 'min:1'],
            'wallet_id' => ['required', 'integer'],
            'destination_wallet_id' => ['required_if:type,transfer', 'nullable', 'integer', 'different:wallet_id'],
            'category_id' => ['required_unless:type,transfer', 'nullable', 'integer'],
            'subcategory_id' => ['nullable', 'integer'],
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:1000'],
            'receipt_image' => ['nullable', 'image', 'max:5120'],
            'remove_receipt' => ['nullable', 'boolean'],
            'tags' => ['nullable'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $user = $this->user();
            if (! $user) {
                return;
            }

            $type = (string) $this->input('type');

            if (! Wallet::where('id', $this->input('wallet_id'))->where('user_id', $user->id)->exists()) {
                $validator->errors()->add('wallet_id', 'Dompet asal tidak ditemukan.');
            }

            if ($type === Transaction::TYPE_TRANSFER) {
                $destId = $this->input('destination_wallet_id');
                if (! $destId || ! Wallet::where('id', $destId)->where('user_id', $user->id)->exists()) {
                    $validator->errors()->add('destination_wallet_id', 'Dompet tujuan transfer tidak ditemukan.');
                }

                return;
            }

            $categoryId = $this->input('category_id');
            $category = $categoryId
                ? Category::where('id', $categoryId)->where('user_id', $user->id)->first()
                : null;

            if (! $category || $category->type !== $type) {
                $validator->errors()->add('category_id', 'Kategori tidak valid untuk tipe transaksi ini.');

                return;
            }

            $subcategoryId = $this->input('subcategory_id');
            if ($subcategoryId) {
                $sub = Category::where('id', $subcategoryId)
                    ->where('user_id', $user->id)
                    ->where('parent_id', $category->id)
                    ->first();
                if (! $sub) {
                    $validator->errors()->add('subcategory_id', 'Subkategori tidak cocok dengan kategori utama.');
                }
            }
        });
    }

    /**
     * Normalize tag names whether passed as array, JSON string, or comma-separated string.
     *
     * @return list<string>|null
     */
    public function parsedTags(): ?array
    {
        if (! $this->has('tags')) {
            return null;
        }

        $raw = $this->input('tags');
        if ($raw === null || $raw === '') {
            return [];
        }

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $items = is_array($decoded) ? $decoded : explode(',', $raw);
        } elseif (is_array($raw)) {
            $items = $raw;
        } else {
            return [];
        }

        return collect($items)
            ->map(fn ($item) => trim((string) $item))
            ->filter(fn (string $item) => $item !== '')
            ->values()
            ->all();
    }
}
