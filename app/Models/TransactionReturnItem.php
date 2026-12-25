<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TransactionReturnItem extends Model
{
    protected $guarded = [];

    public function transactionReturn()
    {
        return $this->belongsTo(TransactionReturn::class);
    }

    public function detail()
    {
        return $this->belongsTo(TransactionDetail::class, 'transaction_detail_id');
    }
}
