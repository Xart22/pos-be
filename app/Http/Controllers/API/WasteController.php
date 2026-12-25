<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Waste;
use App\Services\WasteService;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class WasteController extends Controller
{
    public function __construct(private WasteService $wasteService) {}

    public function index()
    {
        $wastes = Waste::with('bahanBaku:id,kode,name,satuan')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'message' => 'Wastes retrieved successfully',
            'data' => $wastes,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'tanggal' => 'nullable|date',
            'bahan_baku_id' => 'required|exists:bahan_bakus,id',
            'quantity' => 'required|numeric|gt:0',
            'note' => 'nullable|string|max:1000',
        ]);
        $validated['tanggal'] = $validated['tanggal'] ?? BusinessDay::dateFor(now());

        $waste = $this->wasteService->record($validated, Auth::id());

        return response()->json([
            'message' => 'Waste recorded successfully',
            'data' => $waste,
        ], 201);
    }
}
