<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Variant extends Model
{
    use LogsActivity;
    protected $guarded = [];

    protected $hidden = ['created_at', 'updated_at'];


    protected $with = ['options'];

    public function options()
    {
        return $this->hasMany(VariantOption::class)->orderBy('position');
    }
}
