<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_admin_and_demo_user_with_wallets_and_categories(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@bauhausfin.test')->first();
        $user = User::where('email', 'user@bauhausfin.test')->first();

        $this->assertNotNull($admin);
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->is_active);

        $this->assertNotNull($user);
        $this->assertSame('user', $user->role);
        $this->assertCount(2, $user->wallets);
        $this->assertSame(['bank', 'cash'], $user->wallets->pluck('type')->all());
        $this->assertSame(['Bank', 'Tunai'], $user->wallets->pluck('name')->all());
        $this->assertSame([9983000, 16000], $user->wallets->pluck('current_balance')->all());
        $this->assertCount(8, $user->categories);
        $this->assertSame(28, $user->transactions()->count());
    }

    public function test_non_admin_cannot_login_to_admin_panel(): void
    {
        $this->seed(DatabaseSeeder::class);

        $response = $this->post(route('admin.login.post'), [
            'email' => 'user@bauhausfin.test',
            'password' => 'password123',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_can_create_user_edit_reset_password_and_deactivate_revoking_tokens(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@bauhausfin.test')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Statistik Global');

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Budi Santoso',
                'email' => 'budi@bauhausfin.test',
                'password' => 'secret1234',
                'password_confirmation' => 'secret1234',
                'bank_initial_balance' => 500000,
                'cash_initial_balance' => 150000,
            ])
            ->assertRedirect(route('admin.users.index'));

        $created = User::where('email', 'budi@bauhausfin.test')->firstOrFail();
        $this->assertCount(2, $created->wallets);
        $this->assertCount(6, $created->categories);
        $this->assertSame(500000, $created->wallets->firstWhere('type', 'bank')->current_balance);
        $this->assertSame(150000, $created->wallets->firstWhere('type', 'cash')->current_balance);

        $created->createToken('test-device');
        $this->assertCount(1, $created->tokens);

        $this->actingAs($admin)
            ->put(route('admin.users.update', $created), [
                'name' => 'Budi Santoso Updated',
                'email' => 'budi.updated@bauhausfin.test',
            ])
            ->assertRedirect(route('admin.users.edit', $created));

        $created->refresh();
        $this->assertSame('Budi Santoso Updated', $created->name);
        $this->assertSame('budi.updated@bauhausfin.test', $created->email);

        $this->actingAs($admin)
            ->put(route('admin.users.reset-password', $created), [
                'password' => 'newpass1234',
                'password_confirmation' => 'newpass1234',
            ])
            ->assertRedirect(route('admin.users.edit', $created));

        $created->refresh();
        $this->assertTrue(Hash::check('newpass1234', $created->password));

        $created->createToken('second-device');
        $this->assertSame(1, $created->tokens()->count());

        $this->actingAs($admin)
            ->patch(route('admin.users.toggle-status', $created))
            ->assertRedirect();

        $created->refresh();
        $this->assertFalse($created->is_active);
        $this->assertSame(0, $created->tokens()->count());
    }
}
