<?php

namespace App\Http\Controllers;

use App\Models\BahanBaku;
use App\Models\BankAccount;
use App\Models\CashOut;
use App\Services\CashOutService;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CashOutController extends Controller
{
    public function __construct(private CashOutService $cashOuts) {}

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $bahanBaku = BahanBaku::all();
        $businessDate = Carbon::parse(BusinessDay::dateFor(now()));
        $cashOutData = CashOut::whereMonth('tanggal', $businessDate->month)
            ->whereYear('tanggal', $businessDate->year)
            ->get();
        return Inertia::render('cash-flow/cash-out/page', [
            'bahanBaku' => $bahanBaku,
            'bankAccounts' => BankAccount::where('is_active', true)->orderBy('name')->get(['id', 'name', 'type']),
            'cashOutData' => $cashOutData,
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
            'tanggal' => 'nullable|date',
            'total' => 'required|numeric|min:0',
            'description' => 'nullable|string',
            'kategori' => 'nullable|string',
            'source' => 'nullable|string',
            'bank_account_id' => 'nullable|exists:bank_accounts,id',
            'rows' => 'nullable|array',
            'rows.*.bahan_baku_id' => 'required|exists:bahan_bakus,id',
            'rows.*.quantity' => 'required|numeric|gt:0',
            'rows.*.harga' => 'required|numeric|min:0',
            'rows.*.per_unit' => 'nullable|numeric|min:1',
        ]);

        $validated['rows'] = $validated['rows'] ?? [];

        if (empty($validated['rows'])) {
            if (trim((string) ($validated['description'] ?? '')) === '') {
                throw ValidationException::withMessages([
                    'description' => 'Deskripsi wajib diisi untuk cash out non-stok.',
                ]);
            }
            if ((float) $validated['total'] <= 0) {
                throw ValidationException::withMessages([
                    'total' => 'Total cash out non-stok harus > 0.',
                ]);
            }
        }

        try {
            $this->cashOuts->purchase($validated);

            return redirect()->route('cash-out.index')->with('success', 'Cash out processed successfully.');
        } catch (\Throwable $th) {
            return back()->with('error', 'An error occurred: ' . $th->getMessage());
        }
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
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
