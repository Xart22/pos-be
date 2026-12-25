<?php

namespace App\Http\Controllers;

use App\Models\TransactionDetailVariant;
use App\Models\Variant;
use App\Models\VariantOption;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class VariantController extends Controller
{
    public function index()
    {
        $variants = Variant::orderBy('name')->get();

        return Inertia::render('master-data/variants/page', [
            'variants' => $variants,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:variants,name',
            'rules_min' => 'nullable|integer|min:0',
            'rules_max' => 'nullable|integer|min:0',
            'options' => 'required|array|min:2',
            'options.*.name' => 'required|string|max:255',
            'options.*.price' => 'required|numeric|min:0',
            'options.*.position' => 'nullable|integer|min:0',
        ]);

        DB::transaction(function () use ($validated) {
            $variant = Variant::create([
                'name' => $validated['name'],
                'rules_min' => $validated['rules_min'] ?? 0,
                'rules_max' => $validated['rules_max'] ?? 0,
            ]);

            $this->syncOptions($variant, $validated['options']);
        });

        return back()->with('success', 'Variant berhasil ditambahkan.');
    }

    public function update(Request $request, Variant $variant)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('variants', 'name')->ignore($variant->id)],
            'rules_min' => 'nullable|integer|min:0',
            'rules_max' => 'nullable|integer|min:0',
            'options' => 'required|array|min:2',
            'options.*.id' => 'nullable|integer',
            'options.*.name' => 'required|string|max:255',
            'options.*.price' => 'required|numeric|min:0',
            'options.*.position' => 'nullable|integer|min:0',
        ]);

        $existing = $variant->options()->get()->keyBy('id');
        $submittedIds = collect($validated['options'])->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();

        foreach ($submittedIds as $id) {
            if (!$existing->has($id)) {
                throw ValidationException::withMessages([
                    'options' => 'Opsi varian tidak valid.',
                ]);
            }
        }

        $removed = $existing->except($submittedIds);
        foreach ($removed as $option) {
            if (TransactionDetailVariant::where('variant_options_id', $option->id)->exists()) {
                return back()->withErrors([
                    'options' => "Opsi {$option->name} sudah dipakai transaksi dan tidak bisa dihapus.",
                ])->withInput();
            }
        }

        DB::transaction(function () use ($validated, $variant, $removed) {
            $variant->update([
                'name' => $validated['name'],
                'rules_min' => $validated['rules_min'] ?? 0,
                'rules_max' => $validated['rules_max'] ?? 0,
            ]);

            $this->syncOptions($variant, $validated['options']);
            $removed->each->delete();
        });

        return back()->with('success', 'Variant berhasil diperbarui.');
    }

    public function destroy(Variant $variant)
    {
        $variant->delete();

        return back()->with('success', 'Variant berhasil dihapus.');
    }

    private function syncOptions(Variant $variant, array $options): void
    {
        foreach ($options as $index => $option) {
            $data = [
                'name' => $option['name'],
                'price' => $option['price'],
                'position' => $option['position'] ?? $index,
            ];

            if (!empty($option['id'])) {
                VariantOption::where('variant_id', $variant->id)
                    ->whereKey($option['id'])
                    ->update($data);
            } else {
                $variant->options()->create($data);
            }
        }
    }
}
