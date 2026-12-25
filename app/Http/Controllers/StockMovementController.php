<?php

namespace App\Http\Controllers;

use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class StockMovementController extends Controller
{
    public function index(Request $request)
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');

        $query = StockMovement::with('bahanBaku:id,kode,name,satuan')
            ->orderByDesc('id');

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }
        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->input('to'));
        }

        $movements = $query->limit(1000)->get()->map(fn (StockMovement $movement) => [
            'id' => $movement->id,
            'tanggal' => $movement->created_at?->format('Y-m-d H:i:s'),
            'bahan' => $movement->bahanBaku?->name ?? '-',
            'kode' => $movement->bahanBaku?->kode ?? '-',
            'satuan' => $movement->bahanBaku?->satuan,
            'type' => $movement->type,
            'quantity' => (float) $movement->quantity,
            'stock_before' => (float) $movement->stock_before,
            'stock_after' => (float) $movement->stock_after,
            'reference' => $movement->reference_type
                ? class_basename($movement->reference_type) . ' #' . $movement->reference_id
                : '-',
            'note' => $movement->note,
        ]);

        return Inertia::render('stock-movements/page', [
            'movements' => $movements,
            'filters' => $request->only(['type', 'from', 'to']),
        ]);
    }
}
