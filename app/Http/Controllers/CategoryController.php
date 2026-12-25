<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CategoryController extends Controller
{
    public function index()
    {
        $categories = Category::orderBy('position')->orderBy('name')->get();

        return Inertia::render('master-data/categories/page', [
            'categories' => $categories,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:categories,name',
            'icon' => 'nullable|string|max:255',
            'type' => 'nullable|in:kitchen,bar',
            'position' => 'nullable|integer|min:0',
        ]);

        Category::create([
            'name' => $validated['name'],
            'icon' => $validated['icon'] ?? null,
            'type' => $validated['type'] ?? null,
            'position' => $validated['position'] ?? 0,
        ]);

        return back()->with('success', 'Category berhasil ditambahkan.');
    }

    public function update(Request $request, Category $category)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('categories', 'name')->ignore($category->id)],
            'icon' => 'nullable|string|max:255',
            'type' => 'nullable|in:kitchen,bar',
            'position' => 'nullable|integer|min:0',
        ]);

        $category->update([
            'name' => $validated['name'],
            'icon' => $validated['icon'] ?? null,
            'type' => $validated['type'] ?? null,
            'position' => $validated['position'] ?? 0,
        ]);

        return back()->with('success', 'Category berhasil diperbarui.');
    }

    public function destroy(Category $category)
    {
        $category->delete();

        return back()->with('success', 'Category berhasil dihapus.');
    }
}
