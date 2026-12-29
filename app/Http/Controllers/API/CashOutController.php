<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\BahanBaku;
use App\Models\BankAccount;
use App\Models\CashOut;
use App\Services\CashDrawerService;
use App\Services\CashOutService;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CashOutController extends Controller
{
    public function __construct(
        private CashOutService $cashOuts,
        private CashDrawerService $drawers,
    ) {}

    public function ingredients()
    {
        $ingredients = BahanBaku::orderBy('name')->get([
            'id', 'kode', 'name', 'satuan', 'stock', 'per_unit', 'harga',
        ])->map(fn (BahanBaku $bahan) => [
            'id' => $bahan->id,
            'kode' => $bahan->kode,
            'name' => $bahan->name,
            'satuan' => $bahan->satuan,
            'stock' => (float) $bahan->stock,
            'per_unit' => (float) $bahan->per_unit,
            'harga' => (float) $bahan->harga,
        ]);

        return response()->json([
            'message' => 'Ingredients retrieved successfully',
            'data' => $ingredients,
        ]);
    }

    public function bankAccounts()
    {
        $accounts = BankAccount::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'account_number'])
            ->map(fn (BankAccount $account) => [
                'id' => $account->id,
                'name' => $account->name,
                'type' => $account->type,
                'account_number' => $account->account_number,
            ]);

        return response()->json([
            'message' => 'Bank accounts retrieved successfully',
            'data' => $accounts,
        ]);
    }

    public function index(Request $request)
    {
        $query = CashOut::orderByDesc('tanggal')->orderByDesc('id');

        if ($request->query('session') === 'active') {
            $active = $this->drawers->active();
            if (!$active) {
                return response()->json([
                    'message' => 'Cash outs retrieved successfully',
                    'data' => [],
                ]);
            }
            $query->whereBetween('created_at', [$active->created_at, now()]);
        }

        if ($request->filled('tanggal')) {
            $query->whereDate('tanggal', $request->input('tanggal'));
        }

        return response()->json([
            'message' => 'Cash outs retrieved successfully',
            'data' => $query->limit(200)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'tanggal' => 'nullable|date',
            'total' => 'required|numeric|min:0',
            'description' => 'nullable|string|max:1000',
            'kategori' => 'nullable|in:Kitchen,Bar,Operasional,Lainnya',
            'source' => 'required|in:Cash,Debit',
            'bank_account_id' => 'nullable|exists:bank_accounts,id',
            'rows' => 'nullable|array',
            'rows.*.bahan_baku_id' => 'required|exists:bahan_bakus,id',
            'rows.*.quantity' => 'required|numeric|gt:0',
            'rows.*.harga' => 'required|numeric|min:0',
            'rows.*.per_unit' => 'nullable|numeric|min:1',
        ]);

        $validated['rows'] = $validated['rows'] ?? [];
        $validated['tanggal'] = $validated['tanggal'] ?? BusinessDay::dateFor(now());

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

        if ($validated['source'] === 'Cash' && !$this->drawers->active()) {
            throw ValidationException::withMessages([
                'cash_drawer' => 'Cash drawer belum dibuka atau sudah ditutup. Buka drawer dulu untuk cash out tunai.',
            ]);
        }

        try {
            $cashOut = $this->cashOuts->purchase($validated);

            return response()->json([
                'message' => 'Cash out processed successfully',
                'data' => $cashOut,
            ], 201);
        } catch (ValidationException $th) {
            throw $th;
        } catch (\Throwable $th) {
            return response()->json([
                'message' => 'Failed to process cash out',
                'error' => $th->getMessage(),
            ], 500);
        }
    }
}
