<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\Cashbon;
use App\Models\CashDrawer;
use App\Services\PeriodClosingService;
use App\Services\WhatsAppNotifier;
use App\Support\BusinessDay;
use App\Support\NotificationSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CashbonController extends Controller
{
    public function __construct(
        private PeriodClosingService $periods,
        private WhatsAppNotifier $notifier,
    ) {}

    public function index()
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');

        $cashbons = Cashbon::with(['user:id,name,nip,role', 'bankAccount:id,name'])
            ->orderByDesc('created_at')
            ->get();

        return Inertia::render('cashbon/page', [
            'cashbons' => $cashbons,
            'bankAccounts' => BankAccount::where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'account_number']),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
            'source' => 'required|in:Cash,Transfer',
            'keterangan' => 'nullable|string|max:1000',
        ]);

        $tanggal = BusinessDay::dateFor(now());
        $this->periods->assertOpen($tanggal, 'tanggal');

        // Pegawai cukup memilih Cash/Transfer. Rekening sumber dipilih admin saat approval.
        $cashbon = Cashbon::create([
            'user_id' => Auth::id(),
            'jumlah' => $validated['amount'],
            'source' => $validated['source'],
            'bank_account_id' => null,
            'status' => 'Diajukan',
            'tanggal' => $tanggal,
            'keterangan' => $validated['keterangan'] ?? null,
        ]);
        $this->notifyNewRequest($cashbon);

        return back()->with('success', 'Pengajuan kasbon berhasil dikirim.');
    }

    public function updateStatus(Request $request, Cashbon $cashbon)
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');

        $validated = $request->validate([
            'status' => 'required|in:Disetujui,Ditolak',
            'keterangan' => 'nullable|string|max:1000',
            'bank_account_id' => 'nullable|integer|exists:bank_accounts,id',
        ]);

        if ($cashbon->status !== 'Diajukan') {
            return back()->with('error', 'Kasbon yang sudah diproses tidak dapat diubah statusnya.');
        }

        if ($validated['status'] === 'Disetujui') {
            $this->periods->assertOpen((string) $cashbon->tanggal, 'status');

            if (($cashbon->source ?? 'Cash') === 'Cash' && !CashDrawer::whereNull('closed_at')->exists()) {
                return back()->with('error', 'Kasbon Cash butuh cash drawer aktif. Buka cash drawer dulu atau minta pegawai memilih Transfer.');
            }

            if (($cashbon->source ?? 'Cash') === 'Transfer') {
                $bankAccountId = $validated['bank_account_id'] ?? $cashbon->bank_account_id;
                $account = BankAccount::whereKey($bankAccountId ?? 0)->where('is_active', true)->first();
                if (!$account) {
                    return back()->with('error', 'Pilih rekening sumber aktif untuk kasbon Transfer.');
                }
                $validated['bank_account_id'] = $account->id;
            }
        }

        try {
            DB::transaction(function () use ($cashbon, $validated) {
                $cashbon->status = $validated['status'];
                if (array_key_exists('keterangan', $validated)) {
                    $cashbon->keterangan = $validated['keterangan'];
                }
                if ($validated['status'] === 'Disetujui') {
                    $cashbon->bank_account_id = ($cashbon->source ?? 'Cash') === 'Transfer'
                        ? $validated['bank_account_id']
                        : null;
                }
                $cashbon->save();
            });
        } catch (ValidationException $th) {
            return back()->with('error', collect($th->errors())->flatten()->first());
        }

        $this->notifyEmployeeStatus($cashbon->fresh('user'));

        return back()->with('success', 'Status kasbon berhasil diperbarui.');
    }

    private function notifyNewRequest(Cashbon $cashbon): void
    {
        try {
            $user = $cashbon->user;
            $lines = [
                '*PENGAJUAN KASBON BARU*',
                'Nama: ' . ($user?->name ?? '-'),
                'NIP: ' . ($user?->nip ?? '-'),
                'Jumlah: Rp ' . number_format((float) $cashbon->jumlah, 0, ',', '.'),
                'Diterima: ' . ($cashbon->source ?? 'Cash'),
                'Tanggal: ' . $cashbon->tanggal,
            ];
            if (!empty($cashbon->keterangan)) {
                $lines[] = 'Keterangan: ' . $cashbon->keterangan;
            }
            $this->notifier->sendToSetting(NotificationSettings::CASHBON, implode("\n", $lines));
        } catch (\Throwable $th) {
            \Illuminate\Support\Facades\Log::warning('Gagal kirim notif pengajuan kasbon: ' . $th->getMessage());
        }
    }

    private function notifyEmployeeStatus(Cashbon $cashbon): void
    {
        try {
            $user = $cashbon->user;
            $chatId = NotificationSettings::chatIdForPhone($user?->phone);
            if (!$chatId) {
                return;
            }
            $lines = [
                '*STATUS KASBON*',
                'Halo ' . ($user?->name ?? 'Pegawai') . ',',
                'Pengajuan kasbon Rp ' . number_format((float) $cashbon->jumlah, 0, ',', '.') . ' tanggal ' . $cashbon->tanggal,
                'Status: ' . $cashbon->status,
            ];
            if (!empty($cashbon->keterangan)) {
                $lines[] = 'Catatan: ' . $cashbon->keterangan;
            }
            $lines[] = $cashbon->status === 'Disetujui'
                ? 'Kasbon sudah disetujui.'
                : 'Kasbon ditolak.';
            $this->notifier->sendToChatIds([$chatId], implode("\n", $lines));
        } catch (\Throwable $th) {
            \Illuminate\Support\Facades\Log::warning('Gagal kirim notif status kasbon: ' . $th->getMessage());
        }
    }
}
