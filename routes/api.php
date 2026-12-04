<?php

use App\Http\Controllers\Api\V1\AnalyticsController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BillReminderController;
use App\Http\Controllers\Api\V1\BudgetController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DebtController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\RecurringTransactionController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SavingsGoalController;
use App\Http\Controllers\Api\V1\TagController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\Api\V1\WalletController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('auth/login', [AuthController::class, 'login']);

    Route::middleware(['auth:sanctum', 'active.user'])->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::put('auth/fcm-token', [AuthController::class, 'updateFcmToken']);

        // Wallets (Bank & Tunai only)
        Route::get('wallets', [WalletController::class, 'index']);
        Route::put('wallets/{wallet}', [WalletController::class, 'update']);

        // Categories & Subcategories
        Route::get('categories', [CategoryController::class, 'index']);
        Route::post('categories', [CategoryController::class, 'store']);
        Route::put('categories/{category}', [CategoryController::class, 'update']);
        Route::delete('categories/{category}', [CategoryController::class, 'destroy']);

        // Tags (Autocomplete)
        Route::get('tags', [TagController::class, 'index']);

        // Transactions & Advanced Filtering
        Route::get('transactions', [TransactionController::class, 'index']);
        Route::post('transactions', [TransactionController::class, 'store']);
        Route::put('transactions/{transaction}', [TransactionController::class, 'update']);
        Route::delete('transactions/{transaction}', [TransactionController::class, 'destroy']);

        // Recurring Transactions (#3)
        Route::get('recurring-transactions', [RecurringTransactionController::class, 'index']);
        Route::post('recurring-transactions', [RecurringTransactionController::class, 'store']);
        Route::put('recurring-transactions/{recurringTransaction}', [RecurringTransactionController::class, 'update']);
        Route::patch('recurring-transactions/{recurringTransaction}/toggle', [RecurringTransactionController::class, 'toggle']);
        Route::delete('recurring-transactions/{recurringTransaction}', [RecurringTransactionController::class, 'destroy']);

        // Budgets (#4)
        Route::get('budgets', [BudgetController::class, 'index']);
        Route::post('budgets', [BudgetController::class, 'store']);
        Route::put('budgets/{budget}', [BudgetController::class, 'update']);
        Route::delete('budgets/{budget}', [BudgetController::class, 'destroy']);

        // Savings Goals (#5)
        Route::get('savings-goals', [SavingsGoalController::class, 'index']);
        Route::post('savings-goals', [SavingsGoalController::class, 'store']);
        Route::put('savings-goals/{savingsGoal}', [SavingsGoalController::class, 'update']);
        Route::delete('savings-goals/{savingsGoal}', [SavingsGoalController::class, 'destroy']);
        Route::post('savings-goals/{savingsGoal}/deposits', [SavingsGoalController::class, 'storeDeposit']);

        // Debts & Receivables (#6)
        Route::get('debts', [DebtController::class, 'index']);
        Route::post('debts', [DebtController::class, 'store']);
        Route::put('debts/{debt}', [DebtController::class, 'update']);
        Route::patch('debts/{debt}/mark-paid', [DebtController::class, 'markPaid']);
        Route::delete('debts/{debt}', [DebtController::class, 'destroy']);

        // Bill Reminders (#7)
        Route::get('bill-reminders', [BillReminderController::class, 'index']);
        Route::post('bill-reminders', [BillReminderController::class, 'store']);
        Route::put('bill-reminders/{billReminder}', [BillReminderController::class, 'update']);
        Route::patch('bill-reminders/{billReminder}/mark-paid', [BillReminderController::class, 'markPaid']);
        Route::delete('bill-reminders/{billReminder}', [BillReminderController::class, 'destroy']);

        // In-App Notifications
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::patch('notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::patch('notifications/{notification}/read', [NotificationController::class, 'markRead']);

        // Dashboard, Reports & Calendar Heatmap (#8, #9, #14)
        Route::get('dashboard', [DashboardController::class, 'index']);
        Route::get('reports/monthly', [ReportController::class, 'monthly']);
        Route::get('reports/yearly', [ReportController::class, 'yearly']);
        Route::get('analytics/calendar-heatmap', [ReportController::class, 'calendarHeatmap']);

        // Smart Analytics Engine (#11, #12, #13, #15, #16, #17, #18)
        Route::prefix('analytics')->group(function (): void {
            Route::get('overview', [AnalyticsController::class, 'overview']);
            Route::get('cashflow-projection', [AnalyticsController::class, 'cashflowProjection']);
            Route::get('anomalies', [AnalyticsController::class, 'anomalies']);
            Route::get('small-expenses', [AnalyticsController::class, 'smallExpenses']);
            Route::get('subscriptions', [AnalyticsController::class, 'subscriptions']);
            Route::post('subscriptions/confirm', [AnalyticsController::class, 'confirmSubscription']);
            Route::post('subscriptions/dismiss', [AnalyticsController::class, 'dismissSubscription']);
            Route::get('health-score', [AnalyticsController::class, 'healthScore']);
            Route::get('insights', [AnalyticsController::class, 'insights']);
        });
    });
});
