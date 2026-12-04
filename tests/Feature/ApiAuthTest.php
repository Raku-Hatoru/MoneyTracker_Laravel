<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_user_can_login_fetch_me_update_fcm_and_logout(): void
    {
        $this->seed(DatabaseSeeder::class);

        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'email' => 'user@bauhausfin.test',
            'password' => 'password123',
            'device_name' => 'pixel-test',
        ]);

        $loginResponse->assertOk()
            ->assertJsonStructure([
                'message',
                'data' => [
                    'token',
                    'token_type',
                    'user' => ['id', 'name', 'email', 'role', 'is_active', 'fcm_token'],
                    'wallets' => [['id', 'name', 'type', 'initial_balance', 'current_balance']],
                    'categories' => [['id', 'name', 'type', 'icon', 'color_hex']],
                ],
            ]);

        $token = $loginResponse->json('data.token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonCount(2, 'data.wallets')
            ->assertJsonCount(8, 'data.categories');

        $this->withToken($token)
            ->putJson('/api/v1/auth/fcm-token', ['fcm_token' => 'fcm-token-sample-123'])
            ->assertOk()
            ->assertJsonPath('data.fcm_token', 'fcm-token-sample-123');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_inactive_user_is_rejected_on_login_and_protected_routes(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'user@bauhausfin.test')->firstOrFail();
        $token = $user->createToken('test-device')->plainTextToken;

        $user->update(['is_active' => false]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'user@bauhausfin.test',
            'password' => 'password123',
        ])->assertStatus(403);

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(403);
    }

    public function test_invalid_credentials_return_401(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'user@bauhausfin.test',
            'password' => 'wrong-password',
        ])->assertStatus(401);
    }
}
