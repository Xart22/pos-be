<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class PeriodClosing extends Model
{
    use LogsActivity;

    protected $guarded = [];
}
