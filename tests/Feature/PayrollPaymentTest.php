<?php

use App\Models\Absensi;
use App\Models\Cashbon;
use App\Models\PayrollPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-29 10:00:00', 'Asia/Jakarta'));

    $this->admin = User::create([
        'name' => 'Admin Payroll',
        'nip' => 920,
        'role' => 'admin',
        'base_gaji' => 0,
        'password' => 'secret',
    ]);
    $this->employee = User::create([
        'name' => 'Pegawai Payroll',
        'nip' => 921,
        'role' => 'waiters',
        'base_gaji' => 2600000,
        'password' => 'secret',
    ]);

    foreach ([['2026-12-01', 'Siang'], ['2026-12-02', 'Siang'], ['2026-12-03', 'Full Time']] as [$tanggal, $shift]) {
        $absensi = new Absensi();
        $absensi->user_id = $this->employee->id;
        $absensi->tanggal = $tanggal;
        $absensi->shift = $shift;
        $absensi->status = 'Hadir';
        $absensi->save();
    }

    Cashbon::create([
        'user_id' => $this->employee->id,
        'tanggal' => '2026-12-10',
        'jumlah' => 50000,
        'source' => 'Cash',
        'status' => 'Disetujui',
    ]);
});

it('marks payroll paid with snapshot totals, shows status on report and employee dashboard, and supports cancel with reason', function () {
    $this->actingAs($this->employee)
        ->post('/payroll-payments', ['user_id' => $this->employee->id, 'period' => '2026-12'])
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->post('/payroll-payments', [
            'user_id' => $this->employee->id,
            'period' => '2026-12',
            'note' => 'Transfer BCA',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $payment = PayrollPayment::firstOrFail();
    expect((float) $payment->total_gaji)->toBe(400000.0)
        ->and((float) $payment->total_cashbon)->toBe(50000.0)
        ->and((float) $payment->take_home)->toBe(350000.0)
        ->and($payment->period)->toBe('2026-12')
        ->and($payment->note)->toBe('Transfer BCA')
        ->and($payment->paid_at)->not->toBeNull();

    $this->withoutVite();
    $this->actingAs($this->admin)->get('/report/2026-12-01/2026-12-31')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('report/page')
            ->where('canManagePayroll', true)
            ->where('payrollPeriod', '2026-12')
            ->where('data_karyawan', function ($rows) {
                $row = collect($rows)->firstWhere('id', $this->employee->id);
                return $row !== null
                    && $row['payroll_payment'] !== null
                    && abs((float) $row['payroll_payment']['take_home'] - 350000.0) < 0.01;
            })
        );

    $this->actingAs($this->employee)->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/pegawai/dashboard')
            ->where('payrollPeriod', '2026-12')
            ->where('payrollPayment.take_home', 350000)
            ->where('payrollHistory.0.period', '2026-12')
        );

    // Batalkan wajib alasan.
    $this->actingAs($this->admin)
        ->delete("/payroll-payments/{$payment->id}", ['reason' => ''])
        ->assertSessionHasErrors('reason');

    $this->actingAs($this->admin)
        ->delete("/payroll-payments/{$payment->id}", ['reason' => 'Salah tandai'])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(PayrollPayment::count())->toBe(0);
});

it('rejects marking admin as paid and rejects period outside YYYY-MM', function () {
    $this->actingAs($this->admin)
        ->post('/payroll-payments', ['user_id' => $this->admin->id, 'period' => '2026-12'])
        ->assertSessionHasErrors('user_id');

    $this->actingAs($this->admin)
        ->post('/payroll-payments', ['user_id' => $this->employee->id, 'period' => '12-2026'])
        ->assertSessionHasErrors('period');

    expect(PayrollPayment::count())->toBe(0);
});
