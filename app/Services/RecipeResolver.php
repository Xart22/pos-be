<?php

namespace App\Services;

use App\Models\Menu;
use App\Models\Recipe;

class RecipeResolver
{
    public function resolve(Menu $menu, array $variantOptionIds = []): ?Recipe
    {
        $recipes = $menu->relationLoaded('recipes')
            ? $menu->recipes
            : $menu->recipes()->with('bahanBakus.bahanBaku')->get();

        foreach ($variantOptionIds as $id) {
            if ($recipe = $recipes->firstWhere('variant_options_id', $id)) {
                return $recipe;
            }
        }

        return $recipes->firstWhere('variant_options_id', null);
    }
}
