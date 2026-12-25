<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Operational extends Model
{
    use LogsActivity;
    protected $guarded = [];
}
