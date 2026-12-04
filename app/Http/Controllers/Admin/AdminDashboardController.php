<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function index(): View
    {
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();

        $totalUsers = User::where('role', 'user')->count();
        $activeUsers = User::where('role', 'user')->where('is_active', true)->count();
        $inactiveUsers = User::where('role', 'user')->where('is_active', false)->count();

        $totalTransactions = Transaction::count();
        $monthlyTxCount = Transaction::whereBetween('transaction_date', [$monthStart, $monthEnd])->count();
        $monthlyVolume = (int) Transaction::whereBetween('transaction_date', [$monthStart, $monthEnd])
            ->whereIn('type', [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE])
            ->sum('amount');

        $avgTxPerUser = $activeUsers > 0 ? round($monthlyTxCount / $activeUsers, 1) : 0.0;

        $userSummaries = User::with('wallets')
            ->withCount([
                'transactions as monthly_transactions_count' => fn ($q) => $q->whereBetween('transaction_date', [$monthStart, $monthEnd]),
                'transactions as total_transactions_count',
            ])
            ->where('role', 'user')
            ->orderByDesc('monthly_transactions_count')
            ->orderByDesc('id')
            ->take(10)
            ->get();

        return view('admin.dashboard', [
            'totalUsers' => $totalUsers,
            'activeUsers' => $activeUsers,
            'inactiveUsers' => $inactiveUsers,
            'totalTransactions' => $totalTransactions,
            'monthlyTxCount' => $monthlyTxCount,
            'monthlyVolume' => $monthlyVolume,
            'avgTxPerUser' => $avgTxPerUser,
            'userSummaries' => $userSummaries,
        ]);
    }
}
