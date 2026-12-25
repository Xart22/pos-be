<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\BahanBaku;
use App\Models\StockMovement;
use Illuminate\Http\Request;

class BahanBakuController extends Controller
{
    public function index()
    {
        return response()->json([
            'message' => 'List of Bahan Baku',
            'data' => BahanBaku::all()
        ]);
    }

    public function show($id)
    {
        $bahanBaku = BahanBaku::find($id);
        if (!$bahanBaku) {
            return response()->json(['message' => 'Bahan Baku not found'], 404);
        }

        return response()->json([
            'message' => 'Detail Bahan Baku',
            'data' => $bahanBaku
        ]);
    }

    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'kode' => 'required|string|max:50|unique:bahan_bakus,kode',
            'name' => 'required|string|max:255',
            'harga' => 'required|numeric|min:0',
            'per_unit' => 'required|numeric|min:1',
            'stock' => 'required|numeric|min:0',
            'satuan' => 'required|string|max:50',
            'deskripsi' => 'nullable|string',
        ]);

        $bahanBaku = BahanBaku::create($validatedData);
        if ((float) $bahanBaku->stock != 0) {
            StockMovement::create([
                'bahan_baku_id' => $bahanBaku->id,
                'type' => 'initial',
                'reference_type' => BahanBaku::class,
                'reference_id' => $bahanBaku->id,
                'quantity' => (float) $bahanBaku->stock,
                'stock_before' => 0,
                'stock_after' => (float) $bahanBaku->stock,
                'note' => 'Stok awal master bahan baku',
            ]);
        }

        return response()->json([
            'message' => 'Bahan Baku created successfully',
            'data' => $bahanBaku
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $bahanBaku = BahanBaku::find($id);
        if (!$bahanBaku) {
            return response()->json(['message' => 'Bahan Baku not found'], 404);
        }

        $validatedData = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'harga' => 'sometimes|required|numeric|min:0',
            'per_unit' => 'sometimes|required|numeric|min:1',
            'stock' => 'sometimes|required|numeric|min:0',
            'satuan' => 'nullable|string|max:50',
            'deskripsi' => 'nullable|string',
        ]);

        $oldStock = (float) $bahanBaku->stock;
        $bahanBaku->update($validatedData);
        $newStock = (float) $bahanBaku->stock;
        if ($newStock !== $oldStock) {
            StockMovement::create([
                'bahan_baku_id' => $bahanBaku->id,
                'type' => 'adjustment',
                'reference_type' => BahanBaku::class,
                'reference_id' => $bahanBaku->id,
                'quantity' => $newStock - $oldStock,
                'stock_before' => $oldStock,
                'stock_after' => $newStock,
                'note' => 'Update master bahan baku',
            ]);
        }

        return response()->json([
            'message' => 'Bahan Baku updated successfully',
            'data' => $bahanBaku
        ]);
    }

    public function destroy($id)
    {
        $bahanBaku = BahanBaku::find($id);
        if (!$bahanBaku) {
            return response()->json(['message' => 'Bahan Baku not found'], 404);
        }

        $bahanBaku->delete();

        return response()->json(['message' => 'Bahan Baku deleted successfully']);
    }
}
