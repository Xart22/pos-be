<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\BankImportBatch;
use App\Models\BankStatementLine;
use App\Services\BankImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class BankImportController extends Controller
{
    public function __construct(private BankImportService $imports) {}

    public function index()
    {
        $this->ensureAdmin();

        $token = session('bank_import_token');
        $preview = $token ? Cache::get("bank_import_{$token}") : null;
        if ($preview) {
            $preview['rows'] = array_slice($preview['rows'], 0, 100);
            $preview['rows_shown'] = count($preview['rows']);
        }

        $batches = BankImportBatch::with('bankAccount:id,name,current_balance')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (BankImportBatch $batch) => [
                'id' => $batch->id,
                'created_at' => $batch->created_at?->format('Y-m-d H:i'),
                'bank_account' => $batch->bankAccount?->name ?? '-',
                'filename' => $batch->filename,
                'period_start' => $batch->period_start,
                'period_end' => $batch->period_end,
                'starting_balance' => (float) $batch->starting_balance,
                'ending_balance' => (float) $batch->ending_balance,
                'total_credit' => (float) $batch->total_credit,
                'total_debit' => (float) $batch->total_debit,
                'imported_rows' => $batch->imported_rows,
                'matched_rows' => $batch->matched_rows,
                'unmatched_rows' => $batch->unmatched_rows,
                'duplicate_rows' => $batch->duplicate_rows,
                'ledger_balance' => (float) ($batch->bankAccount?->current_balance ?? 0),
                'difference' => (float) ($batch->bankAccount?->current_balance ?? 0) - (float) $batch->ending_balance,
                'warnings' => $batch->warnings ?? [],
            ]);

        $lines = BankStatementLine::with(['bankAccount:id,name', 'matchedMutation:id,tanggal,type,amount,description'])
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (BankStatementLine $line) => [
                'id' => $line->id,
                'tanggal' => $line->tanggal,
                'bank_account' => $line->bankAccount?->name ?? '-',
                'description' => $line->description,
                'branch' => $line->branch,
                'amount' => (float) $line->amount,
                'type' => $line->type,
                'balance_after' => $line->balance_after !== null ? (float) $line->balance_after : null,
                'match_status' => $line->match_status,
                'matched_mutation' => $line->matchedMutation
                    ? $line->matchedMutation->tanggal . ' • ' . $line->matchedMutation->type . ' • Rp ' . number_format((float) $line->matchedMutation->amount, 0, ',', '.')
                    : null,
            ]);

        return Inertia::render('cash-flow/bank-imports/page', [
            'accounts' => BankAccount::orderBy('name')->get(['id', 'name', 'account_number', 'current_balance']),
            'batches' => $batches,
            'lines' => $lines,
            'preview' => $preview,
        ]);
    }

    public function previewStore(Request $request)
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'bank_account_id' => 'required|integer|exists:bank_accounts,id',
            'file' => [
                'required',
                'file',
                'max:10240',
                function ($attribute, $value, $fail) {
                    if (!in_array(strtolower($value->getClientOriginalExtension()), ['csv', 'txt'], true)) {
                        $fail('File harus berformat CSV.');
                    }
                },
            ],
        ]);

        $account = BankAccount::findOrFail($validated['bank_account_id']);
        $file = $validated['file'];
        $filename = $file->getClientOriginalName();
        $fileHash = hash_file('sha256', $file->getRealPath());

        if (BankImportBatch::where('bank_account_id', $account->id)->where('file_hash', $fileHash)->exists()) {
            return back()->with('error', 'File CSV ini sudah pernah diimport untuk rekening tersebut.');
        }

        try {
            $preview = $this->imports->parseFile($file->getRealPath(), $account);
        } catch (ValidationException $th) {
            return back()->with('error', collect($th->errors())->flatten()->first());
        }

        $preview['filename'] = $filename;
        $preview['file_hash'] = $fileHash;

        $token = Str::uuid()->toString();
        Cache::put("bank_import_{$token}", $preview, now()->addMinutes(30));
        session()->put('bank_import_token', $token);

        return redirect()->route('bank-imports.index');
    }

    public function commit(Request $request)
    {
        $this->ensureAdmin();

        $token = session('bank_import_token');
        $preview = $token ? Cache::get("bank_import_{$token}") : null;
        if (!$preview) {
            return back()->with('error', 'Preview import sudah kedaluwarsa. Upload ulang file CSV.');
        }

        $account = BankAccount::findOrFail($preview['bank_account_id']);

        try {
            $batch = $this->imports->commit($preview, $account, $preview['filename'], $preview['file_hash'], Auth::id());
        } catch (ValidationException $th) {
            return back()->with('error', collect($th->errors())->flatten()->first());
        }

        Cache::forget("bank_import_{$token}");
        session()->forget('bank_import_token');

        return redirect()->route('bank-imports.index')->with(
            'success',
            "Import selesai: {$batch->imported_rows} baris masuk, {$batch->matched_rows} cocok otomatis, {$batch->unmatched_rows} belum cocok."
        );
    }

    public function cancel()
    {
        $this->ensureAdmin();

        $token = session('bank_import_token');
        if ($token) {
            Cache::forget("bank_import_{$token}");
            session()->forget('bank_import_token');
        }

        return redirect()->route('bank-imports.index')->with('success', 'Preview import dibatalkan.');
    }

    private function ensureAdmin(): void
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');
    }
}
