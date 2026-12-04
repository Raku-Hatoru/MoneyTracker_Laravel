<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Debt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DebtController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = $request->user()->debts()->orderByRaw("CASE WHEN status = 'unpaid' THEN 0 ELSE 1 END")->orderBy('due_date');

        if ($request->filled('type') && in_array($request->query('type'), ['debt', 'receivable'], true)) {
            $query->where('type', $request->query('type'));
        }

        if ($request->filled('status') && in_array($request->query('status'), ['unpaid', 'paid'], true)) {
            $query->where('status', $request->query('status'));
        }

        return response()->json([
            'data' => $query->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:debt,receivable'],
            'party_name' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'integer', 'min:1'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $debt = $request->user()->debts()->create([
            ...$validated,
            'status' => Debt::STATUS_UNPAID,
        ]);

        return response()->json([
            'message' => 'Catatan utang/piutang berhasil disimpan.',
            'data' => $debt,
        ], 201);
    }

    public function update(Request $request, Debt $debt): JsonResponse
    {
        abort_if($debt->user_id !== $request->user()->id, 403);

        $validated = $request->validate([
            'type' => ['required', 'in:debt,receivable'],
            'party_name' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'integer', 'min:1'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $debt->update($validated);

        return response()->json([
            'message' => 'Catatan utang/piutang berhasil diperbarui.',
            'data' => $debt->fresh(),
        ]);
    }

    /**
     * Toggle single status unpaid <-> paid (standalone tracker — never mutates wallets).
     */
    public function markPaid(Request $request, Debt $debt): JsonResponse
    {
        abort_if($debt->user_id !== $request->user()->id, 403);

        $newStatus = $debt->status === Debt::STATUS_PAID ? Debt::STATUS_UNPAID : Debt::STATUS_PAID;

        $debt->update([
            'status' => $newStatus,
            'paid_at' => $newStatus === Debt::STATUS_PAID ? now() : null,
        ]);

        return response()->json([
            'message' => $newStatus === Debt::STATUS_PAID
                ? 'Ditandai Lunas (saldo dompet tidak berubah).'
                : 'Status dikembalikan ke Belum Lunas.',
            'data' => $debt->fresh(),
        ]);
    }

    public function destroy(Request $request, Debt $debt): JsonResponse
    {
        abort_if($debt->user_id !== $request->user()->id, 403);

        $debt->delete();

        return response()->json([
            'message' => 'Catatan utang/piutang berhasil dihapus.',
        ]);
    }
}
