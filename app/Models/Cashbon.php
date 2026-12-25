<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Services\BankService;
use App\Support\BusinessDay;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class Cashbon extends Model
{
    use LogsActivity;
    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function cashOut()
    {
        return $this->hasOne(CashOut::class, 'cashbon_id');
    }

    public function bankAccount()
    {
        return $this->belongsTo(BankAccount::class);
    }

    protected static function booted(): void
    {
        static::creating(function (Cashbon $cashbon) {
            if (blank($cashbon->kode)) {
                do {
                    $cashbon->kode = 'CB-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));
                } while (static::where('kode', $cashbon->kode)->exists());
            }
        });

        static::saving(function (Cashbon $cashbon) {
            if (blank($cashbon->source)) {
                $cashbon->source = 'Cash';
            }
            if ($cashbon->status === 'Disetujui') {
                if (!$cashbon->approved_at) {
                    $cashbon->approved_at = now();
                }
                if (!$cashbon->approved_by && Auth::id()) {
                    $cashbon->approved_by = Auth::id();
                }
            } else {
                $cashbon->approved_at = null;
                $cashbon->approved_by = null;
            }
        });

        // Kasbon tunai dicatat sebagai Cash Out (description netral, tanpa nama pegawai),
        // bukan pos terpisah di cash drawer.
        static::saved(function (Cashbon $cashbon) {
            if ($cashbon->status !== 'Disetujui' || $cashbon->cashOut()->exists()) {
                return;
            }

            $isTransfer = $cashbon->source === 'Transfer';
            $tanggal = BusinessDay::dateFor($cashbon->approved_at ?? now());
            $cashOut = CashOut::create([
                'tanggal' => $tanggal,
                'bahan_baku_id' => null,
                'cashbon_id' => $cashbon->id,
                'bank_account_id' => $isTransfer ? $cashbon->bank_account_id : null,
                'description' => 'Kasbon pegawai',
                'kategori' => 'Lainnya',
                // Pegawai memilih Cash atau Transfer; Transfer dicatat sebagai Cash Out Debit
                // sehingga tidak mengurangi expected cash drawer.
                'source' => $isTransfer ? 'Debit' : 'Cash',
                'amount' => (int) round((float) $cashbon->jumlah),
            ]);

            if ($isTransfer) {
                if (!$cashbon->bank_account_id) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'bank_account_id' => 'Rekening bank wajib untuk kasbon Transfer.',
                    ]);
                }
                $account = BankAccount::findOrFail($cashbon->bank_account_id);
                app(BankService::class)->recordMutation(
                    $account,
                    'debit',
                    (int) round((float) $cashbon->jumlah),
                    $tanggal,
                    'Kasbon pegawai',
                    $cashOut,
                    $cashbon->approved_by ?: Auth::id()
                );
            }
        });
    }
}
