<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Menu extends Model
{
    use LogsActivity;
    protected $guarded = [];
    protected $hidden = ['created_at', 'updated_at'];

    protected $with = ['category', 'variants', 'recipes'];
    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function variants()
    {
        return $this->hasMany(MenuOption::class, 'menu_id')->orderBy('position')->with('variant');
    }

    public function recipes()
    {
        return $this->hasMany(Recipe::class, 'menu_id')->with('bahanBakus');
    }
}
