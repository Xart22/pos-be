<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Transaction extends Model
{
    use LogsActivity;
    protected $guarded = [];

    protected $casts = [
        'paid_at' => 'datetime',
        'voided_at' => 'datetime',
    ];

    public function scopeExcludeCanceled($query)
    {
        return $query->where('status', '!=', 'CANCEL')
            ->where(fn ($q) => $q->whereNull('payment_status')->orWhere('payment_status', '!=', 'UNPAID'));
    }

    /**
     * Filter transaksi berdasarkan tanggal pembayaran (fallback created_at untuk data lama).
     */
    public function scopePaidBetween($query, $start, $end)
    {
        return $query->whereRaw('COALESCE(paid_at, created_at) BETWEEN ? AND ?', [$start, $end]);
    }

    public function paidDate()
    {
        return $this->paid_at ?? $this->created_at;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }


    public function detail()
    {
        return $this->hasMany(TransactionDetail::class)->with('menu');
    }

    public function details()
    {
        return $this->hasMany(TransactionDetail::class);
    }

    public function promo()
    {
        return $this->belongsTo(Promo::class);
    }

    public function returns()
    {
        return $this->hasMany(TransactionReturn::class);
    }
}
