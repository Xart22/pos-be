<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class CashDrawer extends Model
{
    use LogsActivity;
    protected $guarded = [];

    protected $casts = [
        'closed_at' => 'datetime',
        'corrected_at' => 'datetime',
    ];
}
