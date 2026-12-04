<?php

namespace App\Services;

use App\Models\Category;
use App\Models\User;
use App\Models\Wallet;

class UserProvisioningService
{
    /**
     * Default categories seeded for every newly created mobile user.
     *
     * @return list<array{name: string, type: string, icon: string, color_hex: string}>
     */
    public static function defaultCategories(): array
    {
        return [
            ['name' => 'Gaji', 'type' => Category::TYPE_INCOME, 'icon' => 'payments', 'color_hex' => '#465B8B'],
            ['name' => 'Makan', 'type' => Category::TYPE_EXPENSE, 'icon' => 'restaurant', 'color_hex' => '#B7102A'],
            ['name' => 'Transportasi', 'type' => Category::TYPE_EXPENSE, 'icon' => 'directions_car', 'color_hex' => '#465B8B'],
            ['name' => 'Tagihan', 'type' => Category::TYPE_EXPENSE, 'icon' => 'receipt_long', 'color_hex' => '#FDAB12'],
            ['name' => 'Hiburan', 'type' => Category::TYPE_EXPENSE, 'icon' => 'movie', 'color_hex' => '#B7102A'],
            ['name' => 'Lainnya', 'type' => Category::TYPE_EXPENSE, 'icon' => 'category', 'color_hex' => '#1C1B1B'],
        ];
    }

    /**
     * Provision the exact 2 default wallets (Bank & Tunai) and 6 basic categories for a user.
     */
    public function provisionDefaults(User $user, int $bankInitialBalance = 0, int $cashInitialBalance = 0): void
    {
        Wallet::firstOrCreate(
            ['user_id' => $user->id, 'type' => Wallet::TYPE_BANK],
            [
                'name' => 'Bank',
                'initial_balance' => $bankInitialBalance,
                'current_balance' => $bankInitialBalance,
            ],
        );

        Wallet::firstOrCreate(
            ['user_id' => $user->id, 'type' => Wallet::TYPE_CASH],
            [
                'name' => 'Tunai',
                'initial_balance' => $cashInitialBalance,
                'current_balance' => $cashInitialBalance,
            ],
        );

        if ($user->categories()->count() === 0) {
            foreach (self::defaultCategories() as $category) {
                $user->categories()->create($category);
            }
        }
    }
}
