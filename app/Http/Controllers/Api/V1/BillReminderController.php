<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BillReminder;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BillReminderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $bills = $request->user()
            ->billReminders()
            ->with('category')
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderBy('due_date')
            ->get();

        return response()->json([
            'data' => $bills,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request);

        $bill = $request->user()->billReminders()->create([
            ...$validated,
            'status' => BillReminder::STATUS_PENDING,
        ]);

        return response()->json([
            'message' => 'Pengingat tagihan berhasil dibuat.',
            'data' => $bill->load('category'),
        ], 201);
    }

    public function update(Request $request, BillReminder $billReminder): JsonResponse
    {
        abort_if($billReminder->user_id !== $request->user()->id, 403);

        $validated = $this->validatePayload($request);
        $billReminder->update($validated);

        return response()->json([
            'message' => 'Pengingat tagihan berhasil diperbarui.',
            'data' => $billReminder->fresh('category'),
        ]);
    }

    public function markPaid(Request $request, BillReminder $billReminder): JsonResponse
    {
        abort_if($billReminder->user_id !== $request->user()->id, 403);

        $nextBill = null;

        DB::transaction(function () use ($billReminder, &$nextBill): void {
            if ($billReminder->status === BillReminder::STATUS_PAID) {
                $billReminder->update(['status' => BillReminder::STATUS_PENDING]);

                return;
            }

            $billReminder->update(['status' => BillReminder::STATUS_PAID]);

            if ($billReminder->is_recurring_monthly) {
                $nextDue = Carbon::parse($billReminder->due_date)->addMonthNoOverflow();
                $nextBill = BillReminder::create([
                    'user_id' => $billReminder->user_id,
                    'title' => $billReminder->title,
                    'amount' => $billReminder->amount,
                    'due_date' => $nextDue->toDateString(),
                    'category_id' => $billReminder->category_id,
                    'is_recurring_monthly' => true,
                    'remind_days_before' => $billReminder->remind_days_before,
                    'status' => BillReminder::STATUS_PENDING,
                ]);
            }
        });

        return response()->json([
            'message' => $nextBill
                ? 'Tagihan ditandai dibayar dan jadwal bulan depan otomatis dibuat.'
                : 'Status tagihan berhasil diperbarui.',
            'data' => $billReminder->fresh('category'),
            'next_bill' => $nextBill?->load('category'),
        ]);
    }

    public function destroy(Request $request, BillReminder $billReminder): JsonResponse
    {
        abort_if($billReminder->user_id !== $request->user()->id, 403);

        $billReminder->delete();

        return response()->json([
            'message' => 'Pengingat tagihan berhasil dihapus.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'integer', 'min:1'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'category_id' => ['nullable', 'integer'],
            'is_recurring_monthly' => ['nullable', 'boolean'],
            'remind_days_before' => ['nullable', 'integer', 'min:0', 'max:30'],
        ]);

        if (! empty($validated['category_id'])) {
            $exists = Category::where('id', $validated['category_id'])
                ->where('user_id', $request->user()->id)
                ->exists();
            if (! $exists) {
                throw ValidationException::withMessages(['category_id' => ['Kategori tidak valid.']]);
            }
        }

        $validated['is_recurring_monthly'] = (bool) ($validated['is_recurring_monthly'] ?? false);
        $validated['remind_days_before'] = (int) ($validated['remind_days_before'] ?? 3);

        return $validated;
    }
}
