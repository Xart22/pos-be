<?php

use App\Models\BankAccount;
use App\Models\BankImportBatch;
use App\Models\BankMutation;
use App\Models\BankStatementLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-25 10:00:00', 'Asia/Jakarta'));

    $this->admin = User::create([
        'name' => 'Admin Import',
        'nip' => 910,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $this->employee = User::create([
        'name' => 'Kasir Import',
        'nip' => 911,
        'role' => 'kasir',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $this->bank = BankAccount::create([
        'name' => 'BCA Bisnis',
        'type' => 'bank',
        'account_number' => '2801246151',
        'opening_balance' => 1000,
        'current_balance' => 1000,
        'is_active' => true,
    ]);
    $this->ledgerMutation = BankMutation::create([
        'bank_account_id' => $this->bank->id,
        'tanggal' => '2026-11-01',
        'type' => 'credit',
        'amount' => 500,
        'description' => 'Settlement internal',
    ]);
});

function bcaCsv(string $ending = '1300.00'): string
{
    return implode("\n", [
        "Account No.,=,'2801246151",
        'Name,=,FAJAR RIZKI NUGRAHA',
        'Currency,=,IDR',
        '',
        'Date,Description,Branch,Amount,,Balance',
        "'01/11/2026,TRSF E-BANKING CR 0111/FTSCY/WS9503110890000.00       SILVI YANDRI TRIKA,'0283,500.00,CR,1500.00",
        "'02/11/2026,BIAYA ADM ,'0000,200.00,DB,1300.00",
        'Starting Balance,=,1000.00',
        'Credit,=,500.00',
        'Debet,=,200.00',
        "Ending Balance,=,{$ending}",
    ]);
}

it('previews and imports BCA CSV, validates running balance, dedupes, and auto-matches internal mutations', function () {
    $this->actingAs($this->employee)->get('/cash-flow/bank-imports')->assertForbidden();
    $this->actingAs($this->employee)->post('/cash-flow/bank-imports/preview', [
        'bank_account_id' => $this->bank->id,
        'file' => UploadedFile::fake()->createWithContent('mutasi.csv', bcaCsv()),
    ])->assertForbidden();

    $this->actingAs($this->admin)->post('/cash-flow/bank-imports/preview', [
        'bank_account_id' => $this->bank->id,
        'file' => UploadedFile::fake()->createWithContent('mutasi_nov.csv', bcaCsv()),
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/cash-flow/bank-imports')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('cash-flow/bank-imports/page')
            ->where('preview.rows_count', 2)
            ->where('preview.duplicate_count', 0)
            ->where('preview.starting_balance', 1000)
            ->where('preview.ending_balance', 1300)
            ->where('preview.total_credit', 500)
            ->where('preview.total_debit', 200)
            ->where('preview.warnings', [])
        );

    $this->actingAs($this->admin)->post('/cash-flow/bank-imports/commit')
        ->assertRedirect()
        ->assertSessionHas('success');

    $batch = BankImportBatch::firstOrFail();
    expect($batch->imported_rows)->toBe(2)
        ->and($batch->matched_rows)->toBe(1)
        ->and($batch->unmatched_rows)->toBe(1)
        ->and($batch->duplicate_rows)->toBe(0)
        ->and((float) $batch->ending_balance)->toBe(1300.0)
        ->and((float) $batch->starting_balance)->toBe(1000.0);

    $lines = BankStatementLine::orderBy('tanggal')->get();
    expect($lines)->toHaveCount(2)
        ->and($lines[0]->type)->toBe('credit')
        ->and((float) $lines[0]->amount)->toBe(500.0)
        ->and($lines[0]->match_status)->toBe('matched')
        ->and($lines[0]->matched_mutation_id)->toBe($this->ledgerMutation->id)
        ->and($lines[1]->type)->toBe('debit')
        ->and((float) $lines[1]->amount)->toBe(200.0)
        ->and($lines[1]->match_status)->toBe('unmatched');

    // Ledger bank tidak diubah otomatis oleh import statement.
    expect((float) $this->bank->fresh()->current_balance)->toBe(1000.0);

    // File yang sama tidak bisa diimport dua kali.
    $this->actingAs($this->admin)->post('/cash-flow/bank-imports/preview', [
        'bank_account_id' => $this->bank->id,
        'file' => UploadedFile::fake()->createWithContent('mutasi_nov.csv', bcaCsv()),
    ])->assertSessionHas('error');
    expect(BankImportBatch::count())->toBe(1);
});

it('rejects CSV with mismatched ending balance or wrong account number', function () {
    $this->actingAs($this->admin)->post('/cash-flow/bank-imports/preview', [
        'bank_account_id' => $this->bank->id,
        'file' => UploadedFile::fake()->createWithContent('salah_saldo.csv', bcaCsv('9999.00')),
    ])->assertSessionHas('error');

    $wrongAccount = str_replace("Account No.,=,'2801246151", "Account No.,=,'9999999999", bcaCsv());
    $this->actingAs($this->admin)->post('/cash-flow/bank-imports/preview', [
        'bank_account_id' => $this->bank->id,
        'file' => UploadedFile::fake()->createWithContent('salah_rekening.csv', $wrongAccount),
    ])->assertSessionHas('error');

    expect(BankImportBatch::count())->toBe(0)
        ->and(BankStatementLine::count())->toBe(0);
});
