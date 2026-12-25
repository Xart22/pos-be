<?php

namespace App\Http\Controllers;

use App\Models\CashIn;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CashInController extends Controller
{
    public function index()
    {
        $cashIns = CashIn::orderByDesc('created_at')->get();
        return Inertia::render('cash-flow/cash-in/page', [
            'cashIns' => $cashIns,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'description' => 'nullable|string|max:1000',
            'amount' => 'required|numeric|min:0',
        ]);

        CashIn::create($validated);

        return back()->with('success', 'Cash in berhasil disimpan.');
    }

    public function update(Request $request, CashIn $cashIn)
    {
        $validated = $request->validate([
            'description' => 'nullable|string|max:1000',
            'amount' => 'required|numeric|min:0',
        ]);

        $cashIn->update($validated);

        return back()->with('success', 'Cash in berhasil diperbarui.');
    }

    public function destroy(CashIn $cashIn)
    {
        $cashIn->delete();

        return back()->with('success', 'Cash in berhasil dihapus.');
    }
}
