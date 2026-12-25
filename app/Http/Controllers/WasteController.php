<?php

namespace App\Http\Controllers;

use App\Models\Waste;
use App\Services\WasteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class WasteController extends Controller
{
    public function __construct(private WasteService $wasteService) {}

    public function index()
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');

        $wastes = Waste::with(['bahanBaku:id,kode,name,satuan', 'user:id,name'])
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get();

        return Inertia::render('waste/page', [
            'wastes' => $wastes,
            'bahanBakus' => \App\Models\BahanBaku::orderBy('name')->get(['id', 'kode', 'name', 'satuan', 'stock', 'per_unit']),
        ]);
    }

    public function store(Request $request)
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');

        $validated = $request->validate([
            'tanggal' => 'required|date',
            'bahan_baku_id' => 'required|exists:bahan_bakus,id',
            'quantity' => 'required|numeric|gt:0',
            'note' => 'nullable|string|max:1000',
        ]);

        $this->wasteService->record($validated, Auth::id());

        return back()->with('success', 'Waste berhasil dicatat.');
    }
}
