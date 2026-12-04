<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\RecurringTransaction;
use App\Models\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RecurringTransactionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = $request->user()
            ->recurringTransactions()
            ->with(['wallet', 'category', 'subcategory'])
            ->orderByDesc('is_active')
            ->orderBy('next_run_date')
            ->get();

        return response()->json([
            'data' => $items,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request);
        $validated['next_run_date'] = $validated['start_date'];
        $validated['is_active'] = $validated['is_active'] ?? true;

        $recurring = $request->user()->recurringTransactions()->create($validated);

        return response()->json([
            'message' => 'Jadwal transaksi berulang berhasil dibuat.',
            'data' => $recurring->load(['wallet', 'category', 'subcategory']),
        ], 201);
    }

    public function update(Request $request, RecurringTransaction $recurringTransaction): JsonResponse
    {
        abort_if($recurringTransaction->user_id !== $request->user()->id, 403);

        $validated = $this->validatePayload($request);
        $recurringTransaction->update($validated);

        return response()->json([
            'message' => 'Jadwal transaksi berulang berhasil diperbarui.',
            'data' => $recurringTransaction->fresh(['wallet', 'category', 'subcategory']),
        ]);
    }

    public function toggle(Request $request, RecurringTransaction $recurringTransaction): JsonResponse
    {
        abort_if($recurringTransaction->user_id !== $request->user()->id, 403);

        $recurringTransaction->update([
            'is_active' => ! $recurringTransaction->is_active,
        ]);

        return response()->json([
            'message' => $recurringTransaction->is_active
                ? 'Transaksi berulang diaktifkan.'
                : 'Transaksi berulang dinonaktifkan.',
            'data' => $recurringTransaction->fresh(['wallet', 'category', 'subcategory']),
        ]);
    }

    public function destroy(Request $request, RecurringTransaction $recurringTransaction): JsonResponse
    {
        abort_if($recurringTransaction->user_id !== $request->user()->id, 403);

        $recurringTransaction->delete();

        return response()->json([
            'message' => 'Jadwal transaksi berulang berhasil dihapus.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request): array
    {
        $user = $request->user();
        $validated = $request->validate([
            'wallet_id' => ['required', 'integer'],
            'category_id' => ['required', 'integer'],
            'subcategory_id' => ['nullable', 'integer'],
            'type' => ['required', 'in:income,expense'],
            'amount' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:120'],
            'frequency' => ['required', 'in:daily,weekly,monthly,yearly'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if (! Wallet::where('id', $validated['wallet_id'])->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['wallet_id' => ['Dompet tidak valid.']]);
        }

        $category = Category::where('id', $validated['category_id'])
            ->where('user_id', $user->id)
            ->first();

        if (! $category || $category->type !== $validated['type']) {
            throw ValidationException::withMessages(['category_id' => ['Kategori tidak sesuai tipe transaksi.']]);
        }

        if (! empty($validated['subcategory_id'])) {
            $subOk = Category::where('id', $validated['subcategory_id'])
                ->where('user_id', $user->id)
                ->where('parent_id', $category->id)
                ->exists();
            if (! $subOk) {
                throw ValidationException::withMessages(['subcategory_id' => ['Subkategori tidak cocok dengan kategori utama.']]);
            }
        }

        return $validated;
    }
}
