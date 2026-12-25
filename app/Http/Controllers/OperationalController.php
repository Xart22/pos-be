<?php

namespace App\Http\Controllers;

use App\Models\Operational;
use Illuminate\Http\Request;
use Inertia\Inertia;

class OperationalController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $operationals = Operational::orderBy('created_at', 'desc')->get();
        return Inertia::render('cash-flow/operational/page', [
            'operationals' => $operationals,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'harga' => 'required|numeric|min:0',
            'deskripsi' => 'nullable|string',
        ]);

        Operational::create([
            'name' => $validated['name'],
            'description' => $validated['deskripsi'] ?? '',
            'harga' => $validated['harga'],
        ]);

        return back()->with('success', 'Operational berhasil disimpan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Operational $operational)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'harga' => 'required|numeric|min:0',
            'deskripsi' => 'nullable|string',
        ]);

        $operational->update([
            'name' => $validated['name'],
            'description' => $validated['deskripsi'] ?? '',
            'harga' => $validated['harga'],
        ]);

        return back()->with('success', 'Operational berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Operational $operational)
    {
        $operational->delete();

        return back()->with('success', 'Operational berhasil dihapus.');
    }
}
