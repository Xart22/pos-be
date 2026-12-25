<?php

namespace App\Http\Controllers;

use App\Models\Bahan;
use App\Models\BahanBaku;
use App\Models\Menu;
use App\Models\MenuOption;
use App\Models\Recipe;
use App\Models\VariantOption;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class RecipeController extends Controller
{
    public function index()
    {
        $recipes = Recipe::with(['bahanBakus', 'menu', 'variantOption'])->get();
        $bahanBakus = BahanBaku::all();
        $variantOptions = VariantOption::with('variant')->get();


        $menus = Menu::all();

        // Logic to retrieve and display recipes
        return Inertia::render('master-data/recipes/index', [
            'recipes' => $recipes,
            'bahanBaku' => $bahanBakus,
            'menus' => $menus,
            'variantOptions' => $variantOptions,
        ]);
    }

    public function create()
    {
        // Logic to show form for creating a new recipe
    }

    public function store(Request $request)
    {
        try {
            $data = $request->validate([
                'menu_id' => 'required|exists:menus,id',
                'rows' => 'required|array|min:1',
                'rows.*.ingredien_id' => 'required|exists:bahan_bakus,id',
                'rows.*.quantity' => 'required|numeric|gt:0',
                'rows.*.unit' => 'required|string',
                'instruction' => 'nullable|string',
                'variant_id' => 'nullable|exists:variant_options,id',
            ]);
            if ($unitErrors = $this->unitErrors($data['rows'])) {
                return back()->withErrors($unitErrors)->withInput();
            }
            $variantId = $data['variant_id'] ?? null;
            if (!$this->variantBelongsToMenu($data['menu_id'], $variantId)) {
                return back()->withErrors(['variant_id' => 'Variant tidak terdaftar pada menu ini.'])->withInput();
            }
            if ($this->recipeExists($data['menu_id'], $variantId)) {
                return back()->withErrors(['variant_id' => 'Resep untuk menu dan varian ini sudah ada.'])->withInput();
            }

            DB::beginTransaction();
            $recipe = Recipe::create([
                'menu_id' => $data['menu_id'],
                'instructions' => $data['instruction'] ?? '',
                'variant_options_id' => $variantId,
            ]);

            foreach ($data['rows'] as $row) {
                Bahan::create([
                    'recipe_id' => $recipe->id,
                    'bahan_baku_id' => $row['ingredien_id'],
                    'jumlah' => $row['quantity'],
                    'satuan' => $row['unit'],
                ]);
            }
            DB::commit();
            return redirect()->route('recipes.index')->with('success', 'Recipe created successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('recipes.index')->with('error', 'Failed to create recipe: ' . $e->getMessage());
        }
    }

    public function show($id)
    {
        // Logic to show a specific recipe
    }

    public function edit($id)
    {
        // Logic to show form for editing a recipe
    }

    public function update(Request $request, $id)
    {
        if (auth()->user()->role !== 'admin') {
            return redirect()->route('recipes.index')->with('error', 'Anda tidak memiliki izin untuk mengedit resep.');
        }
        // Logic to update a recipe
        $data = $request->validate([
            'rows' => 'required|array|min:1',
            'rows.*.ingredien_id' => 'required|exists:bahan_bakus,id',
            'rows.*.quantity' => 'required|numeric|gt:0',
            'rows.*.unit' => 'required|string',
            'instruction' => 'nullable|string',
            'variant_id' => 'nullable|exists:variant_options,id',
        ]);
        if ($unitErrors = $this->unitErrors($data['rows'])) {
            return back()->withErrors($unitErrors)->withInput();
        }

        $recipe = Recipe::findOrFail($id);
        $variantId = $data['variant_id'] ?? null;
        if (!$this->variantBelongsToMenu($recipe->menu_id, $variantId)) {
            return back()->withErrors(['variant_id' => 'Variant tidak terdaftar pada menu ini.'])->withInput();
        }
        if ($this->recipeExists($recipe->menu_id, $variantId, $recipe->id)) {
            return back()->withErrors(['variant_id' => 'Resep untuk menu dan varian ini sudah ada.'])->withInput();
        }

        try {
            DB::beginTransaction();
            $recipe->update([
                'instructions' => $data['instruction'] ?? '',
                'variant_options_id' => $variantId,
            ]);
            // Hapus bahan lama
            Bahan::where('recipe_id', $recipe->id)->delete();
            // Tambah bahan baru
            foreach ($data['rows'] as $row) {
                Bahan::create([
                    'recipe_id' => $recipe->id,
                    'bahan_baku_id' => $row['ingredien_id'],
                    'jumlah' => $row['quantity'],
                    'satuan' => $row['unit'],
                ]);
            }
            DB::commit();
            return redirect()->route('recipes.index')->with('success', 'Recipe updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('recipes.index')->with('error', 'Failed to update recipe: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        Recipe::findOrFail($id)->delete();

        return redirect()->route('recipes.index')->with('success', 'Recipe deleted successfully.');
    }

    private function unitErrors(array $rows): array
    {
        $units = BahanBaku::whereIn('id', collect($rows)->pluck('ingredien_id'))
            ->pluck('satuan', 'id');
        $errors = [];

        foreach ($rows as $index => $row) {
            if ((string) $units->get($row['ingredien_id']) !== (string) $row['unit']) {
                $errors["rows.{$index}.unit"] = 'Satuan resep harus sama dengan satuan bahan baku.';
            }
        }

        return $errors;
    }

    private function variantBelongsToMenu(int $menuId, ?int $variantOptionId): bool
    {
        if (!$variantOptionId) {
            return true;
        }

        $variantId = VariantOption::whereKey($variantOptionId)->value('variant_id');

        return $variantId && MenuOption::where('menu_id', $menuId)->where('variant_id', $variantId)->exists();
    }

    private function recipeExists(int $menuId, ?int $variantOptionId, ?int $ignoreId = null): bool
    {
        return Recipe::query()
            ->where('menu_id', $menuId)
            ->when(
                $variantOptionId,
                fn ($q) => $q->where('variant_options_id', $variantOptionId),
                fn ($q) => $q->whereNull('variant_options_id')
            )
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }
}
