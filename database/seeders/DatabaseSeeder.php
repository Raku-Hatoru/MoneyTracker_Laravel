<?php

namespace Database\Seeders;

use App\Models\BillReminder;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Debt;
use App\Models\RecurringTransaction;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use App\Services\UserProvisioningService;
use App\Services\WalletBalanceService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with structured data covering Increments 1-5.
     */
    public function run(): void
    {
        $provisioning = app(UserProvisioningService::class);
        $balanceService = app(WalletBalanceService::class);

        User::updateOrCreate(
            ['email' => 'admin@bauhausfin.test'],
            [
                'name' => 'Administrator',
                'password' => 'password123',
                'role' => 'admin',
                'is_active' => true,
            ],
        );

        $demoUser = User::updateOrCreate(
            ['email' => 'user@bauhausfin.test'],
            [
                'name' => 'Clara Vance',
                'password' => 'password123',
                'role' => 'user',
                'is_active' => true,
            ],
        );

        $provisioning->provisionDefaults($demoUser, 0, 0);

        $demoUser->load('wallets', 'categories');
        $bankWallet = $demoUser->wallets->firstWhere('type', 'bank');
        $cashWallet = $demoUser->wallets->firstWhere('type', 'cash');
        $gajiCat = $demoUser->categories->firstWhere('name', 'Gaji');
        $makanCat = $demoUser->categories->firstWhere('name', 'Makan');
        $transportCat = $demoUser->categories->firstWhere('name', 'Transportasi');
        $tagihanCat = $demoUser->categories->firstWhere('name', 'Tagihan');
        $hiburanCat = $demoUser->categories->firstWhere('name', 'Hiburan');

        if ($makanCat && $demoUser->categories()->where('parent_id', $makanCat->id)->count() === 0) {
            $kopiSub = Category::create([
                'user_id' => $demoUser->id,
                'parent_id' => $makanCat->id,
                'name' => 'Kopi & Camilan',
                'type' => Category::TYPE_EXPENSE,
                'icon' => 'local_cafe',
                'color_hex' => '#B7102A',
            ]);
        } else {
            $kopiSub = $demoUser->categories()->where('parent_id', $makanCat?->id)->first();
        }

        if ($transportCat && $demoUser->categories()->where('parent_id', $transportCat->id)->count() === 0) {
            Category::create([
                'user_id' => $demoUser->id,
                'parent_id' => $transportCat->id,
                'name' => 'Commuter & Ojek',
                'type' => Category::TYPE_EXPENSE,
                'icon' => 'train',
                'color_hex' => '#465B8B',
            ]);
        }

        // Seed Planning modules first so budget evaluator works during transaction seeding
        if ($demoUser->recurringTransactions()->count() === 0 && $bankWallet && $gajiCat && $tagihanCat) {
            RecurringTransaction::create([
                'user_id' => $demoUser->id,
                'wallet_id' => $bankWallet->id,
                'category_id' => $gajiCat->id,
                'type' => 'income',
                'amount' => 6500000,
                'title' => 'Gaji Bulanan',
                'frequency' => 'monthly',
                'start_date' => now()->startOfMonth()->toDateString(),
                'next_run_date' => now()->addMonthNoOverflow()->startOfMonth()->toDateString(),
                'is_active' => true,
            ]);

            RecurringTransaction::create([
                'user_id' => $demoUser->id,
                'wallet_id' => $bankWallet->id,
                'category_id' => $tagihanCat->id,
                'type' => 'expense',
                'amount' => 350000,
                'title' => 'Langganan Internet Fiber',
                'frequency' => 'monthly',
                'start_date' => now()->startOfMonth()->addDays(4)->toDateString(),
                'next_run_date' => now()->addMonthNoOverflow()->startOfMonth()->addDays(4)->toDateString(),
                'is_active' => true,
            ]);
        }

        if ($demoUser->budgets()->count() === 0 && $makanCat && $transportCat) {
            Budget::create([
                'user_id' => $demoUser->id,
                'category_id' => $makanCat->id,
                'period_month' => (int) now()->month,
                'period_year' => (int) now()->year,
                'limit_amount' => 1500000,
            ]);

            Budget::create([
                'user_id' => $demoUser->id,
                'category_id' => $transportCat->id,
                'period_month' => (int) now()->month,
                'period_year' => (int) now()->year,
                'limit_amount' => 400000,
            ]);
        }

        if ($demoUser->savingsGoals()->count() === 0) {
            $goal = SavingsGoal::create([
                'user_id' => $demoUser->id,
                'name' => 'Dana Darurat 6 Bulan',
                'target_amount' => 15000000,
                'current_amount' => 3500000,
                'target_date' => now()->addMonths(8)->toDateString(),
                'color_hex' => '#465B8B',
                'icon' => 'savings',
            ]);

            $goal->deposits()->create([
                'amount' => 2000000,
                'deposit_date' => now()->subDays(20)->toDateString(),
                'note' => 'Setoran awal tabungan',
            ]);
            $goal->deposits()->create([
                'amount' => 1500000,
                'deposit_date' => now()->subDays(5)->toDateString(),
                'note' => 'Sisihan bonus proyek',
            ]);
        }

        if ($demoUser->debts()->count() === 0) {
            Debt::create([
                'user_id' => $demoUser->id,
                'type' => Debt::TYPE_DEBT,
                'party_name' => 'Raka Pratama',
                'amount' => 300000,
                'due_date' => now()->addDays(2)->toDateString(),
                'status' => Debt::STATUS_UNPAID,
                'note' => 'Patungan sewa alat studio',
            ]);

            Debt::create([
                'user_id' => $demoUser->id,
                'type' => Debt::TYPE_RECEIVABLE,
                'party_name' => 'Studio Desain Kita',
                'amount' => 750000,
                'due_date' => now()->addDays(7)->toDateString(),
                'status' => Debt::STATUS_UNPAID,
                'note' => 'Reimburse cetak poster',
            ]);
        }

        if ($demoUser->billReminders()->count() === 0) {
            BillReminder::create([
                'user_id' => $demoUser->id,
                'title' => 'Tagihan Listrik PLN',
                'amount' => 420000,
                'due_date' => now()->addDays(2)->toDateString(),
                'category_id' => $tagihanCat?->id,
                'is_recurring_monthly' => true,
                'remind_days_before' => 3,
                'status' => BillReminder::STATUS_PENDING,
            ]);

            BillReminder::create([
                'user_id' => $demoUser->id,
                'title' => 'Iuran Air PDAM',
                'amount' => 125000,
                'due_date' => now()->addDays(6)->toDateString(),
                'category_id' => $tagihanCat?->id,
                'is_recurring_monthly' => true,
                'remind_days_before' => 3,
                'status' => BillReminder::STATUS_PENDING,
            ]);
        }

        // Transactions supporting Increments 2-5 analytics:
        // - Income this month (6,500,000) & last month (6,000,000)
        // - Transfer Bank -> Tunai (1,000,000)
        // - 11 transactions in Makan (10 normal 35k-55k + 1 outlier 650k -> Z-Score > 2 SD)
        // - 3 monthly subscription candidates (Cloud Storage Pro 99,000 spaced ~30 days)
        // - Small recurring expenses <= Q1 in last 30 days (Parkir motor 5,000 x4, Kopi pagi 15,000 x3)
        // - Transportasi increase vs last month & Hiburan decrease vs last month
        if ($demoUser->transactions()->count() === 0 && $bankWallet && $cashWallet && $gajiCat && $makanCat && $transportCat && $tagihanCat && $hiburanCat) {
            $today = now();
            $lastMonth = now()->subMonthNoOverflow();

            // Last month baseline
            $balanceService->createTransaction($demoUser, [
                'wallet_id' => $bankWallet->id,
                'category_id' => $gajiCat->id,
                'type' => Transaction::TYPE_INCOME,
                'amount' => 6000000,
                'transaction_date' => $lastMonth->copy()->day(1)->toDateString(),
                'note' => 'Gaji Bulan Lalu',
            ], ['gaji', 'bulanan']);

            $balanceService->createTransaction($demoUser, [
                'wallet_id' => $cashWallet->id,
                'category_id' => $transportCat->id,
                'type' => Transaction::TYPE_EXPENSE,
                'amount' => 150000,
                'transaction_date' => $lastMonth->copy()->day(12)->toDateString(),
                'note' => 'Transportasi bulan lalu',
            ]);

            $balanceService->createTransaction($demoUser, [
                'wallet_id' => $bankWallet->id,
                'category_id' => $hiburanCat->id,
                'type' => Transaction::TYPE_EXPENSE,
                'amount' => 450000,
                'transaction_date' => $lastMonth->copy()->day(18)->toDateString(),
                'note' => 'Konser & buku desain',
            ]);

            // Current month income + Bank -> Tunai transfer
            $balanceService->createTransaction($demoUser, [
                'wallet_id' => $bankWallet->id,
                'category_id' => $gajiCat->id,
                'type' => Transaction::TYPE_INCOME,
                'amount' => 6500000,
                'transaction_date' => $today->copy()->startOfMonth()->toDateString(),
                'note' => 'Gaji Bulanan Studio',
            ], ['bulanan', 'gaji']);

            $balanceService->createTransaction($demoUser, [
                'wallet_id' => $bankWallet->id,
                'destination_wallet_id' => $cashWallet->id,
                'type' => Transaction::TYPE_TRANSFER,
                'amount' => 1000000,
                'transaction_date' => $today->copy()->startOfMonth()->toDateString(),
                'note' => 'Tarik tunai ATM',
            ], ['tarik-tunai']);

            // 10 normal Makan transactions (35,000 - 55,000) + 1 outlier (650,000) => 11 total for Z-Score > 2 SD
            $mealAmounts = [40000, 45000, 38000, 50000, 42000, 55000, 35000, 48000, 44000, 52000];
            foreach ($mealAmounts as $idx => $amt) {
                $balanceService->createTransaction($demoUser, [
                    'wallet_id' => $cashWallet->id,
                    'category_id' => $makanCat->id,
                    'type' => Transaction::TYPE_EXPENSE,
                    'amount' => $amt,
                    'transaction_date' => $today->copy()->subDays(min($idx, $today->day - 1))->toDateString(),
                    'note' => 'Makan siang harian',
                ], ['harian']);
            }

            // Outlier expense in Makan -> triggers Z-Score > 2.0
            $balanceService->createTransaction($demoUser, [
                'wallet_id' => $bankWallet->id,
                'category_id' => $makanCat->id,
                'type' => Transaction::TYPE_EXPENSE,
                'amount' => 650000,
                'transaction_date' => $today->toDateString(),
                'note' => 'Traktiran tim studio',
            ], ['traktiran']);

            // 3 monthly subscription candidates (~30 days apart, same amount 99,000)
            foreach ([60, 30, 0] as $daysAgo) {
                $balanceService->createTransaction($demoUser, [
                    'wallet_id' => $bankWallet->id,
                    'category_id' => $tagihanCat->id,
                    'type' => Transaction::TYPE_EXPENSE,
                    'amount' => 99000,
                    'transaction_date' => $today->copy()->subDays($daysAgo)->toDateString(),
                    'note' => 'Cloud Storage Pro',
                ], ['langganan']);
            }

            // Small recurring expenses (Latte Factor <= Q1): Parkir motor 5,000 x4 + Kopi susu 15,000 x3
            foreach ([1, 2, 3, 4] as $dAgo) {
                $balanceService->createTransaction($demoUser, [
                    'wallet_id' => $cashWallet->id,
                    'category_id' => $transportCat->id,
                    'type' => Transaction::TYPE_EXPENSE,
                    'amount' => 5000,
                    'transaction_date' => $today->copy()->subDays($dAgo)->toDateString(),
                    'note' => 'Parkir motor',
                ], ['parkir']);
            }
            foreach ([1, 3, 5] as $dAgo) {
                $balanceService->createTransaction($demoUser, [
                    'wallet_id' => $cashWallet->id,
                    'category_id' => $makanCat->id,
                    'subcategory_id' => $kopiSub?->id,
                    'type' => Transaction::TYPE_EXPENSE,
                    'amount' => 15000,
                    'transaction_date' => $today->copy()->subDays($dAgo)->toDateString(),
                    'note' => 'Kopi susu pagi',
                ], ['kopi']);
            }

            // Transportasi surge this month (320,000) vs last month (150,000)
            $balanceService->createTransaction($demoUser, [
                'wallet_id' => $cashWallet->id,
                'category_id' => $transportCat->id,
                'type' => Transaction::TYPE_EXPENSE,
                'amount' => 320000,
                'transaction_date' => $today->toDateString(),
                'note' => 'Isi BBM & tol bulanan',
            ], ['transport']);

            // Hiburan reduction this month (120,000) vs last month (450,000)
            $balanceService->createTransaction($demoUser, [
                'wallet_id' => $bankWallet->id,
                'category_id' => $hiburanCat->id,
                'type' => Transaction::TYPE_EXPENSE,
                'amount' => 120000,
                'transaction_date' => $today->toDateString(),
                'note' => 'Tiket bioskop akhir pekan',
            ], ['hiburan']);
        }
    }
}
