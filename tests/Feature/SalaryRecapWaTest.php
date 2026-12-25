<?php

use App\Models\Absensi;
use App\Models\Cashbon;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-25 10:00:00', 'Asia/Jakarta'));

    $this->admin = User::create([
        'name' => 'Admin Gaji',
        'nip' => 996,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $this->employee = User::create([
        'name' => 'Budi Karyawan',
        'nip' => 997,
        'phone' => '081234567890',
        'role' => 'kasir',
        'base_gaji' => 2600000,
        'password' => 'secret',
    ]);
    $this->withoutPhone = User::create([
        'name' => 'Tanpa Nomor',
        'nip' => 998,
        'phone' => null,
        'role' => 'waiters',
        'base_gaji' => 2600000,
        'password' => 'secret',
    ]);

    foreach ([['2026-12-24', 'Pagi'], ['2026-12-25', 'Full Time']] as [$tanggal, $shift]) {
        $absensi = new Absensi();
        $absensi->user_id = $this->employee->id;
        $absensi->tanggal = $tanggal;
        $absensi->shift = $shift;
        $absensi->status = 'Hadir';
        $absensi->save();
    }
    Cashbon::create([
        'user_id' => $this->employee->id,
        'tanggal' => '2026-12-25',
        'jumlah' => 30000,
        'status' => 'Disetujui',
    ]);
});

it('prepares phone and wa.me salary recap message in report data', function () {
    $this->withoutVite();

    $this->actingAs($this->admin)->get('/report/2026-12-24/2026-12-25')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('report/page')
            ->where('canSendSalaryRecap', true)
            ->where('data_karyawan', function ($rows) {
                $rows = collect($rows);
                $budi = $rows->firstWhere('name', 'Budi Karyawan');
                $tanpa = $rows->firstWhere('name', 'Tanpa Nomor');

                return $rows->count() === 2
                    && $budi !== null
                    && $budi['phone'] === '081234567890'
                    && $budi['id'] === $this->employee->id
                    && abs((float) $budi['total_gaji'] - 300000.0) < 0.01
                    && abs((float) $budi['total_cashbon'] - 30000.0) < 0.01
                    && abs((float) $budi['gaji_bersih'] - 270000.0) < 0.01
                    && str_contains($budi['wa_recap_message'], 'Budi Karyawan')
                    && str_contains($budi['wa_recap_message'], 'Gaji Pokok: Rp 2.600.000')
                    && str_contains($budi['wa_recap_message'], 'Total Beban Gaji: Rp 300.000')
                    && str_contains($budi['wa_recap_message'], 'Kasbon Disetujui: Rp 30.000')
                    && str_contains($budi['wa_recap_message'], 'Gaji Take Home (Setelah Kasbon): Rp 270.000')
                    && $tanpa !== null
                    && $tanpa['phone'] === null;
            })
        );
});

it('hides send recap permission for non-admin report viewer', function () {
    $this->withoutVite();

    $this->actingAs($this->employee)->get('/report/2026-12-24/2026-12-25')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('report/page')->where('canSendSalaryRecap', false));
});

it('stores nullable phone on users', function () {
    $this->actingAs($this->admin)->post('/users', [
        'name' => 'Pegawai Baru',
        'nip' => '999',
        'phone' => '081298765432',
        'role' => 'barista',
        'base_gaji' => 2000000,
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $user = User::where('nip', 999)->firstOrFail();
    expect($user->phone)->toBe('081298765432');

    $this->actingAs($this->admin)->put("/users/{$user->id}", [
        'name' => 'Pegawai Baru',
        'nip' => '999',
        'phone' => '',
        'role' => 'barista',
        'base_gaji' => 2000000,
        'password' => '',
        'password_confirmation' => '',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($user->fresh()->phone)->toBeNull();
});
