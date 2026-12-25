<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\Cashbon;
use App\Models\CashDrawer;
use App\Services\PeriodClosingService;
use App\Support\BusinessDay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CashbonController extends Controller
{
    public function __construct(private PeriodClosingService $periods) {}

    public function index()
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');

        $cashbons = Cashbon::with(['user:id,name,nip,role', 'bankAccount:id,name'])
            ->orderByDesc('created_at')
            ->get();

        return Inertia::render('cashbon/page', [
            'cashbons' => $cashbons,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
            'source' => 'required|in:Cash,Transfer',
            'bank_account_id' => 'nullable|exists:bank_accounts,id',
            'keterangan' => 'nullable|string|max:1000',
        ]);

        if ($validated['source'] === 'Transfer') {
            $account = BankAccount::whereKey($validated['bank_account_id'] ?? 0)->where('is_active', true)->first();
            if (!$account) {
                throw ValidationException::withMessages([
                    'bank_account_id' => 'Pilih rekening bank tujuan untuk kasbon Transfer.',
                ]);
            }
        }

        $tanggal = BusinessDay::dateFor(now());
        $this->periods->assertOpen($tanggal, 'tanggal');

        Cashbon::create([
            'user_id' => Auth::id(),
            'jumlah' => $validated['amount'],
            'source' => $validated['source'],
            'bank_account_id' => $validated['source'] === 'Transfer' ? $validated['bank_account_id'] : null,
            'status' => 'Diajukan',
            'tanggal' => $tanggal,
            'keterangan' => $validated['keterangan'] ?? null,
        ]);

        return back()->with('success', 'Pengajuan kasbon berhasil dikirim.');
    }

    public function updateStatus(Request $request, Cashbon $cashbon)
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');

        $validated = $request->validate([
            'status' => 'required|in:Disetujui,Ditolak',
            'keterangan' => 'nullable|string|max:1000',
        ]);

        if ($cashbon->status !== 'Diajukan') {
            return back()->with('error', 'Kasbon yang sudah diproses tidak dapat diubah statusnya.');
        }

        if ($validated['status'] === 'Disetujui') {
            $this->periods->assertOpen((string) $cashbon->tanggal, 'status');

            if (($cashbon->source ?? 'Cash') === 'Cash' && !CashDrawer::whereNull('closed_at')->exists()) {
                return back()->with('error', 'Kasbon Cash butuh cash drawer aktif. Buka cash drawer dulu atau minta pegawai memilih Transfer.');
            }
        }

        try {
            DB::transaction(function () use ($cashbon, $validated) {
                $cashbon->status = $validated['status'];
                if (array_key_exists('keterangan', $validated)) {
                    $cashbon->keterangan = $validated['keterangan'];
                }
                $cashbon->save();
            });
        } catch (ValidationException $th) {
            return back()->with('error', collect($th->errors())->flatten()->first());
        }

        return back()->with('success', 'Status kasbon berhasil diperbarui.');
    }
}
