<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TransactionDetailIngredient extends Model
{
    protected $guarded = [];

    public function detail()
    {
        return $this->belongsTo(TransactionDetail::class, 'transaction_detail_id');
    }

    public function bahanBaku()
    {
        return $this->belongsTo(BahanBaku::class, 'bahan_baku_id');
    }
}
