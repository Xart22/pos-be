<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class VariantOption extends Model
{
    use LogsActivity;
    protected $guarded = [];

    protected $hidden = ['created_at', 'updated_at'];


    public function variant()
    {
        return $this->belongsTo(Variant::class);
    }
}
