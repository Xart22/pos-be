<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankMutation extends Model
{
    protected $guarded = [];

    public function bankAccount()
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function reference()
    {
        return $this->morphTo();
    }

    public function statementLine()
    {
        return $this->hasOne(BankStatementLine::class, 'matched_mutation_id');
    }
}
