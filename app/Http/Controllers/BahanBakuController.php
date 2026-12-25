<?php

namespace App\Http\Controllers;

use App\Models\BahanBaku;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class BahanBakuController extends Controller
{
    public function index()
    {
        $bahanBaku = BahanBaku::all()->map(function ($bahan) {
            // default
            $bahan->total = 0;

            if ($bahan->per_unit == 0 || $bahan->stock <= 0) {
                return $bahan;
            }

            $unitPrice = $bahan->harga / $bahan->per_unit; // harga per 1 satuan
            $bahan->total = $unitPrice * $bahan->stock;

            return $bahan;
        });

        return Inertia::render('master-data/bahan-baku/index', [
            'bahanBakus' => $bahanBaku,
        ]);
    }

    public function create()
    {
        // Menampilkan formulir untuk menambahkan bahan baku baru
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'kode' => 'required|string|max:50|unique:bahan_bakus,kode',
            'name' => 'required|string|max:255',
            'harga' => 'required|numeric|min:0',
            'per_unit' => 'required|numeric|min:1',
            'stock' => 'required|numeric|min:0',
            'satuan' => 'required|string|max:50',
            'deskripsi' => 'nullable|string',
        ]);

        $bahanBaku = BahanBaku::create($validated);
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

        return redirect()->route('bahan-baku.index')->with('success', 'Bahan baku berhasil ditambahkan.');
    }

    public function show($id)
    {
        // Menampilkan rincian bahan baku berdasarkan ID
    }

    public function edit($id)
    {
        // Menampilkan formulir untuk mengedit bahan baku yang ada
    }

    public function update(Request $request, $id)
    {
        if (auth()->user()->role !== 'admin') {
            return redirect()->route('bahan-baku.index')->with('error', 'Anda tidak memiliki izin untuk memperbarui bahan baku.');
        }

        $bahanBaku = BahanBaku::where('kode', $id)->firstOrFail();
        $validated = $request->validate([
            'kode' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('bahan_bakus', 'kode')->ignore($bahanBaku->id)],
            'name' => 'required|string|max:255',
            'harga' => 'required|numeric|min:0',
            'per_unit' => 'required|numeric|min:1',
            'stock' => 'required|numeric|min:0',
            'satuan' => 'required|string|max:50',
            'deskripsi' => 'nullable|string',
        ]);

        // Stok tidak diubah dari master; koreksi stok wajib lewat Stock Adjustment (dengan alasan & audit).
        unset($validated['stock']);
        $bahanBaku->update($validated);

        return redirect()->route('bahan-baku.index')->with('success', 'Bahan baku berhasil diperbarui. Perubahan stok gunakan menu Stock Adjustment.');
    }

    public function destroy($id)
    {
        // Menghapus bahan baku berdasarkan ID
        $bahanBaku = BahanBaku::where('kode', $id)->firstOrFail();
        $bahanBaku->delete();
        return redirect()->route('bahan-baku.index')->with('success', 'Bahan baku berhasil dihapus.');
    }
}
