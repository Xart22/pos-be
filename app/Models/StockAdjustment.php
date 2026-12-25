<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class StockAdjustment extends Model
{
    use LogsActivity;

    protected $guarded = [];

    public function bahanBaku()
    {
        return $this->belongsTo(BahanBaku::class, 'bahan_baku_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
