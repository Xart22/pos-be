<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\BankMutation;
use App\Models\PaymentSettlement;
use App\Models\PaymentSettlementItem;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class BankService
{
    public function __construct(private PeriodClosingService $periods) {}

    public function createAccount(array $data): BankAccount
    {
        $opening = (int) round((float) ($data['opening_balance'] ?? 0));
        return BankAccount::create([
            'name' => $data['name'],
            'type' => $data['type'] ?? 'bank',
            'account_number' => $data['account_number'] ?? null,
            'opening_balance' => $opening,
            'current_balance' => $opening,
            'is_active' => true,
        ]);
    }

    public function recordMutation(
        BankAccount $account,
        string $type,
        int $amount,
        string $tanggal,
        string $description,
        ?Model $reference = null,
        ?int $userId = null
    ): BankMutation {
        if (!in_array($type, ['credit', 'debit'], true)) {
            throw new InvalidArgumentException('Tipe mutasi harus credit atau debit.');
        }
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal mutasi harus > 0.']);
        }

        $this->periods->assertOpen($tanggal, 'tanggal');

        return DB::transaction(function () use ($account, $type, $amount, $tanggal, $description, $reference, $userId) {
            $locked = BankAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            if ($locked->balance_start_date && $tanggal < $locked->balance_start_date->toDateString()) {
                throw ValidationException::withMessages([
                    'tanggal' => 'Tanggal mutasi sebelum saldo awal rekening (' . $locked->balance_start_date->toDateString() . ').',
                ]);
            }
            $delta = $type === 'credit' ? $amount : -$amount;
            $newBalance = (int) $locked->current_balance + $delta;
            if ($newBalance < 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Saldo rekening tidak cukup untuk mutasi debit ini.',
                ]);
            }
            $locked->current_balance = $newBalance;
            $locked->save();

            return BankMutation::create([
                'bank_account_id' => $locked->id,
                'tanggal' => $tanggal,
                'type' => $type,
                'amount' => $amount,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'description' => $description,
                'created_by' => $userId,
            ]);
        });
    }

    public function settle(
        array $transactionIds,
        int $bankAccountId,
        string $tanggal,
        int $feeAmount,
        ?string $note,
        ?int $userId
    ): PaymentSettlement {
        $this->periods->assertOpen($tanggal, 'tanggal');

        $ids = collect($transactionIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            throw ValidationException::withMessages(['transaction_ids' => 'Pilih minimal satu transaksi.']);
        }
        if ($feeAmount < 0) {
            throw ValidationException::withMessages(['fee_amount' => 'Biaya settlement tidak boleh negatif.']);
        }

        return DB::transaction(function () use ($ids, $bankAccountId, $tanggal, $feeAmount, $note, $userId) {
            $account = BankAccount::whereKey($bankAccountId)->lockForUpdate()->firstOrFail();

            $transactions = Transaction::excludeCanceled()->whereIn('id', $ids)->get();
            if ($transactions->count() !== $ids->count()) {
                throw ValidationException::withMessages([
                    'transaction_ids' => 'Ada transaksi yang tidak valid, belum dibayar, atau dibatalkan.',
                ]);
            }
            if ($transactions->contains(fn ($trx) => !in_array($trx->payment_method, ['QRIS', 'TRANSFER'], true))) {
                throw ValidationException::withMessages([
                    'transaction_ids' => 'Settlement hanya untuk transaksi QRIS atau Transfer.',
                ]);
            }
            $settledIds = PaymentSettlementItem::whereIn('transaction_id', $ids)->pluck('transaction_id')->all();
            if (!empty($settledIds)) {
                throw ValidationException::withMessages([
                    'transaction_ids' => 'Ada transaksi yang sudah pernah di-settle.',
                ]);
            }

            $gross = (int) round((float) $transactions->sum('total_price'));
            if ($feeAmount > $gross) {
                throw ValidationException::withMessages([
                    'fee_amount' => 'Biaya settlement melebihi total bruto.',
                ]);
            }
            $net = $gross - $feeAmount;

            $settlement = PaymentSettlement::create([
                'bank_account_id' => $account->id,
                'tanggal' => $tanggal,
                'gross_amount' => $gross,
                'fee_amount' => $feeAmount,
                'net_amount' => $net,
                'note' => $note,
                'created_by' => $userId,
            ]);

            foreach ($transactions as $trx) {
                PaymentSettlementItem::create([
                    'payment_settlement_id' => $settlement->id,
                    'transaction_id' => $trx->id,
                    'amount' => (int) round((float) $trx->total_price),
                ]);
            }

            if ($net > 0) {
                $this->recordMutation(
                    $account,
                    'credit',
                    $net,
                    $tanggal,
                    'Settlement pembayaran non-tunai #' . $settlement->id,
                    $settlement,
                    $userId
                );
            }

            return $settlement->load(['items', 'bankAccount']);
        });
    }
}
