<?php

namespace App\Http\Controllers;

use App\Models\BahanBaku;
use App\Models\StockAdjustment;
use App\Services\StockAdjustmentService;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class StockAdjustmentController extends Controller
{
    public function __construct(private StockAdjustmentService $adjustments) {}

    public function index()
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');

        $adjustments = StockAdjustment::with(['bahanBaku:id,kode,name,satuan', 'user:id,name'])
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(300)
            ->get();

        return Inertia::render('stock-adjustments/page', [
            'adjustments' => $adjustments,
            'bahanBakus' => BahanBaku::orderBy('name')->get(['id', 'kode', 'name', 'satuan', 'stock', 'per_unit', 'harga']),
            'today' => BusinessDay::dateFor(now()),
        ]);
    }

    public function store(Request $request)
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');

        $validated = $request->validate([
            'tanggal' => 'required|date',
            'bahan_baku_id' => 'required|exists:bahan_bakus,id',
            'physical_stock' => 'required|numeric|min:0',
            'reason' => 'required|string|max:500',
        ]);

        $this->adjustments->record($validated, Auth::id());

        return back()->with('success', 'Stock adjustment berhasil disimpan.');
    }
}
