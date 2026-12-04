<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Increment2TransactionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->user = User::where('email', 'user@bauhausfin.test')->firstOrFail();
        $this->token = $this->user->createToken('test')->plainTextToken;
    }

    public function test_transaction_create_update_delete_and_transfer_maintain_accurate_balances(): void
    {
        Storage::fake('public');

        $bank = $this->user->wallets()->where('type', 'bank')->firstOrFail();
        $cash = $this->user->wallets()->where('type', 'cash')->firstOrFail();
        $makan = $this->user->categories()->where('name', 'Makan')->firstOrFail();
        $kopiSub = $this->user->categories()->where('name', 'Kopi & Camilan')->firstOrFail();

        // Starting balances from seeder: Bank = 9,983,000, Tunai = 16,000
        $this->assertSame(9983000, $bank->current_balance);
        $this->assertSame(16000, $cash->current_balance);

        // 1. Create expense with receipt upload and tags (15,000 from Tunai)
        $receipt = UploadedFile::fake()->image('struk.jpg');
        $createRes = $this->withToken($this->token)->post('/api/v1/transactions', [
            'type' => 'expense',
            'amount' => 15000,
            'wallet_id' => $cash->id,
            'category_id' => $makan->id,
            'subcategory_id' => $kopiSub->id,
            'transaction_date' => '2026-12-03',
            'note' => 'Matcha Latte',
            'tags' => ['matcha', 'sore'],
            'receipt_image' => $receipt,
        ], ['Accept' => 'application/json']);

        $createRes->assertCreated();
        $txId = $createRes->json('data.id');
        $this->assertNotNull($createRes->json('data.receipt_path'));
        Storage::disk('public')->assertExists($createRes->json('data.receipt_path'));

        $cash->refresh();
        $this->assertSame(1000, $cash->current_balance);

        // 2. Update expense from 15,000 Tunai to 100,000 Bank
        $updateRes = $this->withToken($this->token)->putJson("/api/v1/transactions/{$txId}", [
            'type' => 'expense',
            'amount' => 100000,
            'wallet_id' => $bank->id,
            'category_id' => $makan->id,
            'transaction_date' => '2026-12-03',
            'note' => 'Dinner Updated',
            'tags' => ['dinner'],
        ]);

        $updateRes->assertOk();
        $bank->refresh();
        $cash->refresh();
        $this->assertSame(16000, $cash->current_balance);
        $this->assertSame(9883000, $bank->current_balance);

        // 3. Delete expense restores Bank to 9,983,000
        $this->withToken($this->token)
            ->deleteJson("/api/v1/transactions/{$txId}")
            ->assertOk();

        $bank->refresh();
        $this->assertSame(9983000, $bank->current_balance);
    }

    public function test_advanced_filters_and_transfer_exclusion_from_income_expense_totals(): void
    {
        $cash = $this->user->wallets()->where('type', 'cash')->firstOrFail();
        $makan = $this->user->categories()->where('name', 'Makan')->firstOrFail();

        $res = $this->withToken($this->token)->getJson('/api/v1/transactions');
        $res->assertOk()
            ->assertJsonPath('meta.summary.total_income', 12500000)
            ->assertJsonPath('meta.summary.total_expense', 2501000)
            ->assertJsonPath('meta.summary.net_cashflow', 9999000);

        // Filter by tag & wallet & min_amount
        $filtered = $this->withToken($this->token)
            ->getJson("/api/v1/transactions?wallet_id={$cash->id}&category_id={$makan->id}&tag=kopi&min_amount=10000&max_amount=20000");

        $filtered->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.note', 'Kopi susu pagi');

        // Filter by search matching note
        $searchRes = $this->withToken($this->token)
            ->getJson('/api/v1/transactions?search=Tarik%20tunai');

        $searchRes->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'transfer');
    }

    public function test_category_and_subcategory_crud_and_tag_autocomplete(): void
    {
        $createParent = $this->withToken($this->token)->postJson('/api/v1/categories', [
            'name' => 'Investasi',
            'type' => 'expense',
            'icon' => 'trending_up',
            'color_hex' => '#465B8B',
        ]);
        $createParent->assertCreated();
        $parentId = $createParent->json('data.id');

        $createChild = $this->withToken($this->token)->postJson('/api/v1/categories', [
            'name' => 'Reksa Dana',
            'type' => 'expense',
            'parent_id' => $parentId,
            'icon' => 'savings',
            'color_hex' => '#FDAB12',
        ]);
        $createChild->assertCreated();
        $childId = $createChild->json('data.id');

        $this->withToken($this->token)->putJson("/api/v1/categories/{$childId}", [
            'name' => 'Obligasi',
            'type' => 'expense',
            'parent_id' => $parentId,
            'icon' => 'account_balance',
            'color_hex' => '#B7102A',
        ])->assertOk()->assertJsonPath('data.name', 'Obligasi');

        $this->withToken($this->token)->deleteJson("/api/v1/categories/{$parentId}")->assertOk();
        $this->assertDatabaseMissing('categories', ['id' => $parentId]);
        $this->assertDatabaseMissing('categories', ['id' => $childId]);

        $this->withToken($this->token)
            ->getJson('/api/v1/tags?q=kop')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'kopi');
    }

    public function test_wallet_balance_update(): void
    {
        $cash = $this->user->wallets()->where('type', 'cash')->firstOrFail();

        $this->withToken($this->token)
            ->putJson("/api/v1/wallets/{$cash->id}", [
                'initial_balance' => 100000,
            ])
            ->assertOk()
            ->assertJsonPath('data.initial_balance', 100000)
            ->assertJsonPath('data.current_balance', 116000);
    }
}
