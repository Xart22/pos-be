<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentSettlementItem extends Model
{
    protected $guarded = [];

    public function settlement()
    {
        return $this->belongsTo(PaymentSettlement::class, 'payment_settlement_id');
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }
}
