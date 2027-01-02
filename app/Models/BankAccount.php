<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class BankAccount extends Model
{
    use LogsActivity;

    protected $guarded = [];

    protected $casts = [
        'balance_start_date' => 'date',
    ];

    public function mutations()
    {
        return $this->hasMany(BankMutation::class);
    }

    public function importBatches()
    {
        return $this->hasMany(BankImportBatch::class);
    }
}
