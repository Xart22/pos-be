<?php

use App\Models\BahanBaku;
use App\Models\BankAccount;
use App\Models\Cashbon;
use App\Models\CashDrawer;
use App\Models\CashOut;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Operational;
use App\Models\PeriodClosing;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\Transaction;
use App\Models\User;
use App\Support\BusinessDay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-25 10:00:00', 'Asia/Jakarta'));

    $this->admin = User::create([
        'name' => 'Admin Closing',
        'nip' => 920,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $this->employee = User::create([
        'name' => 'Kasir Closing',
        'nip' => 921,
        'role' => 'kasir',
        'base_gaji' => 2600000,
        'password' => 'secret',
    ]);
    $category = Category::create(['name' => 'Drink', 'position' => 0]);
    $this->menu = Menu::create([
        'category_id' => $category->id,
        'name' => 'Kopi Closing',
        'price' => 20000,
        'description' => 'Test',
        'image' => '',
        'image_local' => '',
        'stock' => 100,
        'is_active' => true,
        'is_online' => false,
    ]);
    $this->bahan = BahanBaku::create([
        'kode' => 'BAHAN-CLOSING',
        'name' => 'Bahan Closing',
        'harga' => 1000,
        'per_unit' => 1,
        'stock' => 100,
        'satuan' => 'Gram',
    ]);
    $this->bank = BankAccount::create([
        'name' => 'BCA Closing',
        'type' => 'bank',
        'opening_balance' => 500000,
        'current_balance' => 500000,
        'is_active' => true,
    ]);
});

it('requires active drawer for Cash out/cashbon Cash and locks cash out date to active drawer business date', function () {
    // Cash Out Cash via web tanpa drawer aktif ditolak.
    $this->actingAs($this->admin)->post('/cash-flow/cash-out', [
        'source' => 'Cash',
        'kategori' => 'Lainnya',
        'description' => 'Ojek',
        'total' => 10000,
        'rows' => [],
    ])->assertSessionHas('error');
    expect(CashOut::count())->toBe(0);

    // Kasbon Cash ditolak saat approve kalau drawer belum aktif.
    $this->actingAs($this->employee)->post('/cashbon/request', [
        'amount' => 25000,
        'source' => 'Cash',
    ])->assertSessionHasNoErrors();
    $cashbon = Cashbon::firstOrFail();
    $this->actingAs($this->admin)->patch("/cashbon/{$cashbon->id}/status", ['status' => 'Disetujui'])
        ->assertSessionHas('error');
    expect($cashbon->fresh()->status)->toBe('Diajukan');

    // Buka drawer lalu cash out dengan tanggal mundur: tanggal dikunci ke business_date drawer aktif.
    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 100000])
        ->assertOk()
        ->assertJsonPath('business_date', '2026-12-25');

    $this->postJson('/api/cash-outs', [
        'tanggal' => '2020-01-01',
        'source' => 'Cash',
        'kategori' => 'Lainnya',
        'description' => 'Ojek',
        'total' => 10000,
        'rows' => [],
    ])->assertCreated()->assertJsonPath('data.tanggal', '2026-12-25');

    $this->actingAs($this->admin)->patch("/cashbon/{$cashbon->id}/status", ['status' => 'Disetujui'])
        ->assertRedirect();
    expect($cashbon->fresh()->status)->toBe('Disetujui');
    $cashOut = CashOut::where('cashbon_id', $cashbon->id)->firstOrFail();
    expect($cashOut->source)->toBe('Cash')
        ->and($cashOut->tanggal)->toBe('2026-12-25');
});

it('locks financial mutations in a closed period and allows unlock by admin with reason', function () {
    // Prepare a paid transaction and close drawer.
    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 100000])->assertOk();
    $this->postJson('/api/transactions/process', [
        'transaction_id' => 'LOCK-1',
        'type' => 'DINE_IN',
        'payment_method' => 'CASH',
        'cash' => 20000,
        'change' => 0,
        'total' => 20000,
        'sub_total' => 20000,
        'discount' => 0,
        'items' => [['menu_id' => $this->menu->id, 'quantity' => 1]],
    ])->assertOk();
    $transaction = Transaction::where('order_id', 'LOCK-1')->firstOrFail();

    $this->postJson('/api/start-open-cash-drawer/close', ['closing_balance' => 120000])->assertOk();
    $drawer = CashDrawer::firstOrFail();
    $operational = Operational::create(['name' => 'Listrik', 'description' => '', 'harga' => 3100000]);

    // Cashbon transfer yang disetujui tidak butuh drawer, tapi tetap kena lock period di tanggal approval.
    $this->postJson('/api/transactions/process', [
        'transaction_id' => 'SHOULD-NOT-EXIST',
        'type' => 'DINE_IN',
        'payment_method' => 'CASH',
        'cash' => 20000,
        'total' => 20000,
        'sub_total' => 20000,
        'discount' => 0,
        'items' => [['menu_id' => $this->menu->id, 'quantity' => 1]],
    ])->assertStatus(422);

    // Non-admin tidak boleh tutup periode.
    $this->actingAs($this->employee)->post('/period-closings', [
        'start_date' => '2026-12-25',
        'end_date' => '2026-12-25',
        'note' => 'Coba',
    ])->assertForbidden();

    $this->actingAs($this->admin)->post('/period-closings', [
        'start_date' => '2026-12-25',
        'end_date' => '2026-12-25',
        'note' => 'Tutup buku Desember',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $closing = PeriodClosing::firstOrFail();
    expect($closing->closed_by)->toBe($this->admin->id)
        ->and($closing->report_snapshot)->not->toBeNull();

    // Ubah master Operational setelah tutup buku: snapshot laporan tidak boleh berubah.
    $operational->update(['harga' => 9300000]);

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/report/2026-12-25/2026-12-25')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('report/page')
            ->where('is_snapshot', true)
            ->where('snapshot_note', 'Tutup buku Desember')
            ->where('data_omset_daily', function ($rows) {
                $row = collect($rows)->firstWhere('date', '2026-12-25');

                return $row !== null && abs((float) $row['cost_operational'] - 100000.0) < 0.01;
            })
        );

    // Open drawer & transaksi ditolak.
    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 10000])
        ->assertStatus(422)
        ->assertJsonValidationErrors('cash_drawer');

    // Void ditolak.
    $this->actingAs($this->admin)->post("/transactions/{$transaction->id}/void", ['reason' => 'Salah input'])
        ->assertSessionHas('error');
    expect($transaction->fresh()->status)->toBe('PROCESS');

    // Waste ditolak.
    $this->postJson('/api/wastes', [
        'tanggal' => '2026-12-25',
        'bahan_baku_id' => $this->bahan->id,
        'quantity' => 1,
    ])->assertStatus(422)->assertJsonValidationErrors('tanggal');

    // Cash Out Debit ditolak.
    $this->actingAs($this->admin)->post('/cash-flow/cash-out', [
        'source' => 'Debit',
        'bank_account_id' => $this->bank->id,
        'kategori' => 'Lainnya',
        'description' => 'Vendor',
        'total' => 10000,
        'rows' => [],
    ])->assertSessionHas('error');
    expect(CashOut::count())->toBe(0);

    // Kasbon request ditolak.
    $this->actingAs($this->employee)->post('/cashbon/request', [
        'amount' => 10000,
        'source' => 'Cash',
    ])->assertSessionHasErrors('tanggal');

    // Stock adjustment ditolak.
    $this->actingAs($this->admin)->post('/stock-adjustments', [
        'tanggal' => '2026-12-25',
        'bahan_baku_id' => $this->bahan->id,
        'physical_stock' => 90,
        'reason' => 'Hitung',
    ])->assertSessionHasErrors('tanggal');
    expect((float) $this->bahan->fresh()->stock)->toBe(100.0);

    // Koreksi closing drawer ditolak.
    $this->actingAs($this->admin)->put("/cash-drawers/{$drawer->id}/correct", [
        'closing_balance' => 120000,
        'correction_note' => 'Koreksi',
    ])->assertSessionHasErrors('closing_balance');

    // Buka kunci butuh alasan.
    $this->actingAs($this->admin)->delete("/period-closings/{$closing->id}", [])
        ->assertSessionHasErrors('reason');

    $this->actingAs($this->admin)->delete("/period-closings/{$closing->id}", ['reason' => 'Perlu koreksi'])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(PeriodClosing::count())->toBe(0);

    // Setelah dibuka, laporan kembali live memakai master terbaru.
    $this->actingAs($this->admin)->get('/report/2026-12-25/2026-12-25')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('report/page')
            ->where('is_snapshot', false)
            ->where('data_omset_daily', function ($rows) {
                $row = collect($rows)->firstWhere('date', '2026-12-25');

                return $row !== null && abs((float) $row['cost_operational'] - 300000.0) < 0.01;
            })
        );

    // Setelah dibuka, buka drawer kembali bisa.
    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 10000])->assertOk();
});

it('blocks closing a period while a cash drawer in that period is still open', function () {
    $this->postJson('/api/start-open-cash-drawer', ['opening_balance' => 100000])->assertOk();

    $this->actingAs($this->admin)->post('/period-closings', [
        'start_date' => '2026-12-25',
        'end_date' => '2026-12-25',
        'note' => 'Tutup',
    ])->assertSessionHasErrors('start_date');

    expect(PeriodClosing::count())->toBe(0);
});

it('records official stock adjustments with reason, movement, audit, and ignores stock changes from master edit', function () {
    // Non-admin tidak boleh.
    $this->actingAs($this->employee)->post('/stock-adjustments', [
        'tanggal' => '2026-12-25',
        'bahan_baku_id' => $this->bahan->id,
        'physical_stock' => 92,
        'reason' => 'Hitung fisik',
    ])->assertForbidden();

    $this->actingAs($this->admin)->post('/stock-adjustments', [
        'tanggal' => '2026-12-25',
        'bahan_baku_id' => $this->bahan->id,
        'physical_stock' => 92,
        'reason' => 'Hitung fisik 25 Des',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect((float) $this->bahan->fresh()->stock)->toBe(92.0);
    $adjustment = StockAdjustment::firstOrFail();
    expect((float) $adjustment->system_stock)->toBe(100.0)
        ->and((float) $adjustment->physical_stock)->toBe(92.0)
        ->and((float) $adjustment->difference)->toBe(-8.0)
        ->and($adjustment->reason)->toBe('Hitung fisik 25 Des')
        ->and($adjustment->approved_by)->toBe($this->admin->id);

    $movement = StockMovement::where('type', 'adjustment')->firstOrFail();
    expect((float) $movement->quantity)->toBe(-8.0)
        ->and((float) $movement->stock_before)->toBe(100.0)
        ->and((float) $movement->stock_after)->toBe(92.0)
        ->and($movement->reference_type)->toBe(StockAdjustment::class);

    // Edit master tidak boleh mengubah stok.
    $this->actingAs($this->admin)->put('/master-data/bahan-baku/BAHAN-CLOSING', [
        'kode' => 'BAHAN-CLOSING',
        'name' => 'Bahan Closing',
        'harga' => 1000,
        'per_unit' => 1,
        'stock' => 500,
        'satuan' => 'Gram',
        'deskripsi' => '',
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect((float) $this->bahan->fresh()->stock)->toBe(92.0);

    // Stok fisik sama ditolak.
    $this->actingAs($this->admin)->post('/stock-adjustments', [
        'tanggal' => '2026-12-25',
        'bahan_baku_id' => $this->bahan->id,
        'physical_stock' => 92,
        'reason' => 'Cek ulang',
    ])->assertSessionHasErrors('physical_stock');

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/stock-adjustments')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('stock-adjustments/page')
            ->has('adjustments', 1)
        );
});
