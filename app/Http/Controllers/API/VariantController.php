<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\TransactionDetailVariant;
use App\Models\Variant;
use App\Models\VariantOption;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class VariantController extends Controller
{
    public function index()
    {
        $variants = Variant::all();
        return response()->json([
            'message' => 'Variants retrieved successfully',
            'variants' => $variants
        ]);
    }

    public function store(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255|unique:variants',
                'options' => 'required|array|min:2',
                'options.*.name' => 'required|string|max:255',
                'options.*.price' => 'required|numeric|min:0',
                'options.*.position' => 'nullable|integer|min:0',
            ]);
            if ($validator->fails()) {
                return response()->json($validator->errors(), 400);
            }

            DB::beginTransaction();
            $data = Variant::create($request->except('_token', 'options'));
            $data->options()->createMany(collect($request->options)->map(fn ($option, $index) => [
                'name' => $option['name'],
                'price' => $option['price'],
                'position' => $option['position'] ?? $index,
            ])->all());
            DB::commit();
            return response()->json([
                'message' => 'Variant created',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            if (str_contains($e->getMessage(), 'Integrity constraint violation: 1062 Duplicate entry')) {
                return response()->json([
                    'message' => 'Data already exists'
                ], 400);
            }
            return response()->json($e->getMessage(), 500);
        }
    }

    public function show($id)
    {
        $variant = Variant::find($id);
        return response()->json($variant);
    }

    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'string',
                'max:255',
                'unique:variants,name,' . $id
            ],
            'options' => 'required|array|min:2',
            'options.*.id' => 'nullable|integer',
            'options.*.name' => 'required|string|max:255',
            'options.*.price' => 'required|numeric|min:0',
            'options.*.position' => 'nullable|integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 400);
        }

        $variant = Variant::findOrFail($id);
        $existing = $variant->options()->get()->keyBy('id');
        $submittedIds = collect($request->options)->pluck('id')->filter()->map(fn ($optionId) => (int) $optionId)->all();

        foreach ($submittedIds as $optionId) {
            if (!$existing->has($optionId)) {
                return response()->json(['message' => 'Opsi varian tidak valid'], 400);
            }
        }

        $removed = $existing->except($submittedIds);
        foreach ($removed as $option) {
            if (TransactionDetailVariant::where('variant_options_id', $option->id)->exists()) {
                return response()->json([
                    'message' => "Opsi {$option->name} sudah dipakai transaksi dan tidak bisa dihapus"
                ], 400);
            }
        }

        DB::beginTransaction();
        $variant->name = $request->name;
        $variant->rules_min = $request->rules_min ?? 0;
        $variant->rules_max = $request->rules_max ?? 0;
        $variant->save();

        foreach ($request->options as $index => $option) {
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
        $removed->each->delete();
        DB::commit();

        return response()->json($variant->fresh(['options']));
    }

    public function destroy($id)
    {
        $variant = Variant::find($id);
        $variant->delete();
        return response()->json($variant);
    }
}
