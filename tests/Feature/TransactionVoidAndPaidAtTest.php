<?php

use App\Models\ActivityLog;
use App\Models\Bahan;
use App\Models\BahanBaku;
use App\Models\CashDrawer;
use App\Models\CashOut;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Recipe;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-25 10:00:00', 'Asia/Jakarta'));

    $this->admin = User::create([
        'name' => 'Admin Void',
        'nip' => 991,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $this->employee = User::create([
        'name' => 'Kasir Void',
        'nip' => 992,
        'role' => 'kasir',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);

    $category = Category::create(['name' => 'Coffee', 'position' => 0]);
    $this->menu = Menu::create([
        'category_id' => $category->id,
        'name' => 'Kopi Void',
        'price' => 20000,
        'description' => 'Test',
        'image' => '',
        'image_local' => '',
        'stock' => 100,
        'is_active' => true,
        'is_online' => false,
    ]);

    $this->coffee = BahanBaku::create([
        'kode' => 'KOPI-VOID',
        'name' => 'Kopi Void',
        'harga' => 1000,
        'per_unit' => 1,
        'stock' => 100,
        'satuan' => 'Gram',
    ]);
    $this->cup = BahanBaku::create([
        'kode' => 'CUP-VOID',
        'name' => 'Cup Void',
        'harga' => 500,
        'per_unit' => 1,
        'stock' => 20,
        'satuan' => 'Pcs',
    ]);

    $recipe = Recipe::create([
        'menu_id' => $this->menu->id,
        'instructions' => 'Base',
        'variant_options_id' => null,
    ]);
    Bahan::create(['recipe_id' => $recipe->id, 'bahan_baku_id' => $this->coffee->id, 'jumlah' => 10, 'satuan' => 'Gram']);
    Bahan::create(['recipe_id' => $recipe->id, 'bahan_baku_id' => $this->cup->id, 'jumlah' => 1, 'satuan' => 'Pcs']);
});

function processVoidSale($test, string $orderId, int $quantity = 2)
{
    return $test->postJson('/api/transactions/process', [
        'transaction_id' => $orderId,
        'type' => 'DINE_IN',
        'payment_method' => 'CASH',
        'cash' => 20000 * $quantity,
        'total' => 20000 * $quantity,
        'sub_total' => 20000 * $quantity,
        'discount' => 0,
        'items' => [[
            'menu_id' => $test->menu->id,
            'quantity' => $quantity,
        ]],
    ]);
}

it('counts an open bill settled in the next shift using paid_at for drawer and report', function () {
    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 100000])->assertOk();

    $this->travelTo(Carbon::parse('2026-12-25 23:30:00', 'Asia/Jakarta'));
    $this->postJson('/api/transactions/open-bill', [
        'transaction_id' => 'OB-SHIFT-1',
        'type' => 'DINE_IN',
        'table_number' => 3,
        'customer_name' => 'Budi',
        'sub_total' => 20000,
        'discount' => 0,
        'total' => 20000,
        'items' => [[
            'menu_id' => $this->menu->id,
            'quantity' => 1,
        ]],
    ])->assertCreated();

    $this->travelTo(Carbon::parse('2026-12-25 23:55:00', 'Asia/Jakarta'));
    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 100000])
        ->assertOk()
        ->assertJsonPath('breakdown.cash_sales', 0)
        ->assertJsonPath('breakdown.expected_balance', 100000);

    $this->travelTo(Carbon::parse('2026-12-26 10:00:00', 'Asia/Jakarta'));
    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 50000])
        ->assertOk()
        ->assertJsonPath('business_date', '2026-12-26');

    $this->postJson('/api/transactions/open-bill/OB-SHIFT-1/settle', [
        'payment_method' => 'cash',
        'cash' => 20000,
        'change' => 0,
        'sub_total' => 20000,
        'discount' => 0,
        'total' => 20000,
    ])->assertOk();

    $bill = Transaction::where('order_id', 'OB-SHIFT-1')->firstOrFail();
    expect($bill->paid_at)->not->toBeNull()
        ->and($bill->paid_at->toDateTimeString())->toBe('2026-12-26 10:00:00');

    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 70000])
        ->assertOk()
        ->assertJsonPath('breakdown.cash_sales', 20000)
        ->assertJsonPath('breakdown.expected_balance', 70000)
        ->assertJsonPath('breakdown.difference', 0);

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/report/2026-12-26/2026-12-26')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('report/page')
            ->where('data_omset_daily', function ($rows) {
                $row = collect($rows)->firstWhere('date', '2026-12-26');

                return $row !== null
                    && abs((float) $row['omset'] - 20000.0) < 0.01
                    && abs((float) $row['cash'] - 20000.0) < 0.01;
            })
        );

    $this->actingAs($this->admin)->get('/report/2026-12-25/2026-12-25')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('report/page')
            ->where('data_omset_daily', function ($rows) {
                $row = collect($rows)->firstWhere('date', '2026-12-25');

                return $row !== null && abs((float) $row['omset']) < 0.01;
            })
        );
});

it('voids a transaction, restores ingredient and menu stock, and excludes it from report and drawer', function () {
    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 100000])->assertOk();

    // Status CANCEL tidak boleh dipakai untuk membuat transaksi baru.
    $this->postJson('/api/transactions/process', [
        'transaction_id' => 'CANCEL-CREATE',
        'type' => 'DINE_IN',
        'status' => 'CANCEL',
        'payment_method' => 'CASH',
        'cash' => 40000,
        'total' => 40000,
        'sub_total' => 40000,
        'items' => [['menu_id' => $this->menu->id, 'quantity' => 2]],
    ])->assertStatus(422)->assertJsonValidationErrors('status');

    processVoidSale($this, 'VOID-1', 2)->assertOk();

    expect((float) $this->coffee->fresh()->stock)->toBe(80.0)
        ->and((float) $this->cup->fresh()->stock)->toBe(18.0)
        ->and((int) $this->menu->fresh()->stock)->toBe(98);

    $transaction = Transaction::where('order_id', 'VOID-1')->firstOrFail();

    // Non-admin tidak boleh void.
    $this->actingAs($this->employee)->post("/transactions/{$transaction->id}/void", ['reason' => 'Coba'])
        ->assertForbidden();

    // Alasan void wajib diisi.
    $this->actingAs($this->admin)->post("/transactions/{$transaction->id}/void", ['reason' => ''])
        ->assertSessionHasErrors('reason');

    $this->actingAs($this->admin)->post("/transactions/{$transaction->id}/void", ['reason' => 'Salah input'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $transaction->refresh();
    expect($transaction->status)->toBe('CANCEL')
        ->and($transaction->voided_by)->toBe($this->admin->id)
        ->and($transaction->void_reason)->toBe('Salah input')
        ->and($transaction->voided_at)->not->toBeNull()
        ->and((float) $this->coffee->fresh()->stock)->toBe(100.0)
        ->and((float) $this->cup->fresh()->stock)->toBe(20.0)
        ->and((int) $this->menu->fresh()->stock)->toBe(100);

    $voiMovements = StockMovement::where('type', 'void')->where('reference_id', $transaction->id)->get();
    expect($voiMovements)->toHaveCount(2)
        ->and((float) $voiMovements->firstWhere('bahan_baku_id', $this->coffee->id)->quantity)->toBe(20.0)
        ->and((float) $voiMovements->firstWhere('bahan_baku_id', $this->cup->id)->quantity)->toBe(2.0);

    // Void kedua ditolak dan stok tidak berubah.
    $this->actingAs($this->admin)->post("/transactions/{$transaction->id}/void", ['reason' => 'Lagi'])
        ->assertSessionHas('error');
    expect((float) $this->coffee->fresh()->stock)->toBe(100.0);

    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 100000])
        ->assertOk()
        ->assertJsonPath('breakdown.cash_sales', 0)
        ->assertJsonPath('breakdown.expected_balance', 100000);

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/report/2026-12-25/2026-12-25')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('report/page')
            ->where('total_subtotal', fn ($v) => abs((float) $v) < 0.01)
            ->where('voids', function ($rows) {
                return count($rows) === 1
                    && $rows[0]['order_id'] === 'VOID-1'
                    && $rows[0]['void_reason'] === 'Salah input'
                    && $rows[0]['voided_by'] === 'Admin Void';
            })
            ->where('data_omset_daily', function ($rows) {
                $row = collect($rows)->firstWhere('date', '2026-12-25');

                return $row !== null && abs((float) $row['omset']) < 0.01;
            })
        );
});

it('lets admin correct a closed drawer closing balance with audit log', function () {
    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 100000])->assertOk();
    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 90000])
        ->assertOk()
        ->assertJsonPath('breakdown.expected_balance', 100000)
        ->assertJsonPath('breakdown.difference', -10000);

    $drawer = CashDrawer::firstOrFail();

    $this->actingAs($this->employee)->put("/cash-drawers/{$drawer->id}/correct", [
        'closing_balance' => 100000,
        'correction_note' => 'Coba koreksi',
    ])->assertForbidden();

    $this->actingAs($this->admin)->put("/cash-drawers/{$drawer->id}/correct", [
        'closing_balance' => 100000,
        'correction_note' => '',
    ])->assertSessionHasErrors('correction_note');

    $this->actingAs($this->admin)->put("/cash-drawers/{$drawer->id}/correct", [
        'closing_balance' => 100000,
        'correction_note' => 'Salah hitung uang',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $drawer->refresh();
    expect((float) $drawer->closing_balance)->toBe(100000.0)
        ->and((float) $drawer->difference)->toBe(0.0)
        ->and((float) $drawer->expected_balance)->toBe(100000.0)
        ->and($drawer->corrected_by)->toBe($this->admin->id)
        ->and($drawer->correction_note)->toBe('Salah hitung uang')
        ->and($drawer->corrected_at)->not->toBeNull();

    expect(ActivityLog::where('action', 'correct_drawer')
        ->where('subject_id', $drawer->id)
        ->where('user_id', $this->admin->id)
        ->exists())->toBeTrue();

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/report/2026-12-25/2026-12-25')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('report/page')
            ->where('data_omset_daily', function ($rows) {
                $row = collect($rows)->firstWhere('date', '2026-12-25');

                return $row !== null
                    && abs((float) $row['closing_balance'] - 100000.0) < 0.01
                    && abs((float) $row['difference']) < 0.01;
            })
        );

    // Legacy drawer tanpa expected tidak bisa dikoreksi otomatis.
    $legacy = CashDrawer::create([
        'business_date' => '2026-12-24',
        'opening_balance' => 50000,
        'closing_balance' => null,
        'expected_balance' => null,
        'closed_at' => now()->subDay(),
    ]);
    $this->actingAs($this->admin)->put("/cash-drawers/{$legacy->id}/correct", [
        'closing_balance' => 50000,
        'correction_note' => 'Legacy',
    ])->assertSessionHasErrors('closing_balance');
});

it('records a cash refund cash-out when voiding a paid cash transaction from a previous drawer session', function () {
    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 100000])->assertOk();
    processVoidSale($this, 'REFUND-1', 1)->assertOk();

    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 120000])
        ->assertOk()
        ->assertJsonPath('breakdown.expected_balance', 120000);

    $transaction = Transaction::where('order_id', 'REFUND-1')->firstOrFail();

    $this->travelTo(Carbon::parse('2026-12-26 10:00:00', 'Asia/Jakarta'));
    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 50000])
        ->assertOk()
        ->assertJsonPath('business_date', '2026-12-26');

    $this->actingAs($this->admin)->post("/transactions/{$transaction->id}/void", ['reason' => 'Komplain'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $refund = CashOut::where('source', 'Cash')->where('kategori', 'Lainnya')->firstOrFail();
    expect((float) $refund->amount)->toBe(20000.0)
        ->and($refund->tanggal)->toBe('2026-12-26')
        ->and((float) $this->coffee->fresh()->stock)->toBe(100.0)
        ->and((float) $this->cup->fresh()->stock)->toBe(20.0);

    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 30000])
        ->assertOk()
        ->assertJsonPath('breakdown.cash_sales', 0)
        ->assertJsonPath('breakdown.cash_out_cash', 20000)
        ->assertJsonPath('breakdown.expected_balance', 30000)
        ->assertJsonPath('breakdown.difference', 0);
});
