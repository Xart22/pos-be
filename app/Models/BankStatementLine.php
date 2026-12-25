<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankStatementLine extends Model
{
    protected $guarded = [];

    public function batch()
    {
        return $this->belongsTo(BankImportBatch::class, 'bank_import_batch_id');
    }

    public function bankAccount()
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function matchedMutation()
    {
        return $this->belongsTo(BankMutation::class, 'matched_mutation_id');
    }
}
