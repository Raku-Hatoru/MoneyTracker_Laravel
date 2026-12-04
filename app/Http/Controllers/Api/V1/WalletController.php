<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Wallet;
use App\Services\WalletBalanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function __construct(
        private readonly WalletBalanceService $balanceService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $wallets = $request->user()->wallets()->get();

        return response()->json([
            'data' => $wallets,
        ]);
    }

    public function update(Request $request, Wallet $wallet): JsonResponse
    {
        abort_if($wallet->user_id !== $request->user()->id, 403);

        $validated = $request->validate([
            'initial_balance' => ['required', 'integer', 'min:0'],
            'current_balance' => ['nullable', 'integer'],
        ]);

        $updated = $this->balanceService->updateWalletBalance(
            wallet: $wallet,
            initialBalance: (int) $validated['initial_balance'],
            currentBalance: array_key_exists('current_balance', $validated) && $validated['current_balance'] !== null
                ? (int) $validated['current_balance']
                : null,
        );

        return response()->json([
            'message' => 'Saldo dompet berhasil diperbarui.',
            'data' => $updated,
        ]);
    }
}
