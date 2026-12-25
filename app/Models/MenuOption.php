<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class MenuOption extends Model
{
    use LogsActivity;
    protected $guarded = [];
    protected $hidden = ['created_at', 'updated_at', 'menu_id', 'variant_id'];

    public function menu()
    {
        return $this->belongsTo(Menu::class, 'menu_id');
    }

    public function variant()
    {
        return $this->belongsTo(Variant::class, 'variant_id');
    }
}
