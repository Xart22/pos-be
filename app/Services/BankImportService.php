<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\BankImportBatch;
use App\Models\BankMutation;
use App\Models\BankStatementLine;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BankImportService
{
    public function parseFile(string $path, BankAccount $account): array
    {
        $handle = fopen($path, 'r');
        if (!$handle) {
            throw ValidationException::withMessages(['file' => 'File CSV tidak bisa dibaca.']);
        }

        $header = [];
        $footer = [];
        $rows = [];
        $warnings = [];
        $seenHeader = false;
        $lineNo = 0;

        while (($cols = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $lineNo++;
            if ($cols === [null] || $cols === []) {
                continue;
            }
            $cols = array_map(fn ($c) => trim((string) $c), $cols);
            if (implode('', $cols) === '') {
                continue;
            }
            $first = trim($cols[0], "\xEF\xBB\xBF ");
            $firstLower = strtolower(rtrim($first, '.,'));

            $footerKey = match ($firstLower) {
                'starting balance' => 'starting_balance',
                'credit' => 'total_credit',
                'debet', 'debit' => 'total_debit',
                'ending balance' => 'ending_balance',
                default => null,
            };
            if ($footerKey) {
                $raw = $cols[2] ?? end($cols);
                $value = $this->parseAmount($raw);
                if ($value !== null) {
                    $footer[$footerKey] = $value;
                }
                continue;
            }

            if (!$seenHeader) {
                if ($firstLower === 'account no') {
                    $header['account_no'] = ltrim(trim($cols[2] ?? ''), "'= ");
                    continue;
                }
                if ($firstLower === 'name') {
                    $header['name'] = ltrim(trim($cols[2] ?? ''), "'= ");
                    continue;
                }
                if ($firstLower === 'date' && str_contains(strtolower(implode(' ', $cols)), 'description')) {
                    $seenHeader = true;
                    continue;
                }
                continue;
            }

            $count = count($cols);
            if ($count < 6) {
                $warnings[] = "Baris {$lineNo} dilewati: kolom kurang dari 6.";
                continue;
            }

            $balance = $this->parseAmount($cols[$count - 1]);
            $typeRaw = strtoupper(trim($cols[$count - 2]));
            $amount = $this->parseAmount($cols[$count - 3]);
            $branch = ltrim(trim($cols[$count - 4]), "'");
            $dateRaw = ltrim(trim($cols[0]), "'");
            $description = trim(implode(', ', array_slice($cols, 1, $count - 5)));

            if (!in_array($typeRaw, ['DB', 'CR'], true)) {
                $warnings[] = "Baris {$lineNo} dilewati: tipe transaksi '{$typeRaw}' tidak dikenal.";
                continue;
            }
            if ($amount === null) {
                $warnings[] = "Baris {$lineNo} dilewati: nominal tidak valid.";
                continue;
            }
            try {
                $tanggal = Carbon::createFromFormat('d/m/Y', $dateRaw)->toDateString();
            } catch (\Throwable) {
                try {
                    $tanggal = Carbon::parse($dateRaw)->toDateString();
                } catch (\Throwable) {
                    $warnings[] = "Baris {$lineNo} dilewati: tanggal '{$dateRaw}' tidak valid.";
                    continue;
                }
            }

            $rows[] = [
                'row_no' => $lineNo,
                'tanggal' => $tanggal,
                'description' => $description,
                'branch' => $branch !== '' ? $branch : null,
                'amount' => round($amount, 2),
                'type' => $typeRaw === 'CR' ? 'credit' : 'debit',
                'balance_after' => $balance !== null ? round($balance, 2) : null,
            ];
        }
        fclose($handle);

        if (empty($rows)) {
            throw ValidationException::withMessages(['file' => 'Tidak ada baris transaksi yang bisa dibaca dari CSV.']);
        }

        if (!empty($account->account_number) && !empty($header['account_no'])
            && preg_replace('/\D+/', '', (string) $account->account_number) !== preg_replace('/\D+/', '', (string) $header['account_no'])) {
            throw ValidationException::withMessages([
                'file' => 'Nomor rekening di CSV (' . $header['account_no'] . ') tidak sama dengan rekening yang dipilih (' . $account->account_number . ').',
            ]);
        }

        $starting = $footer['starting_balance'] ?? null;
        if ($starting === null) {
            $first = $rows[0];
            $signed = $first['type'] === 'credit' ? $first['amount'] : -$first['amount'];
            $starting = round((float) ($first['balance_after'] ?? 0) - $signed, 2);
            $warnings[] = 'Starting Balance tidak ada di file; dihitung dari baris pertama.';
        }

        $totalCredit = round((float) collect($rows)->where('type', 'credit')->sum('amount'), 2);
        $totalDebit = round((float) collect($rows)->where('type', 'debit')->sum('amount'), 2);
        $ending = round($starting + $totalCredit - $totalDebit, 2);

        $errors = [];
        if (isset($footer['total_credit']) && abs($footer['total_credit'] - $totalCredit) > 0.01) {
            $errors[] = 'Total Credit di footer tidak sama dengan jumlah kredit baris.';
        }
        if (isset($footer['total_debit']) && abs($footer['total_debit'] - $totalDebit) > 0.01) {
            $errors[] = 'Total Debet di footer tidak sama dengan jumlah debit baris.';
        }
        if (isset($footer['ending_balance']) && abs($footer['ending_balance'] - $ending) > 0.01) {
            $errors[] = 'Ending Balance di footer tidak sama dengan saldo awal + kredit - debit.';
        }

        $prev = $starting;
        $balanceErrors = 0;
        foreach ($rows as &$row) {
            $expected = round($prev + ($row['type'] === 'credit' ? $row['amount'] : -$row['amount']), 2);
            if ($row['balance_after'] === null) {
                $row['balance_after'] = $expected;
                $warnings[] = "Saldo baris {$row['row_no']} kosong; memakai saldo berjalan.";
            } elseif (abs($row['balance_after'] - $expected) > 0.01) {
                $balanceErrors++;
                if ($balanceErrors <= 5) {
                    $warnings[] = "Saldo baris {$row['row_no']} tidak nyambung (file: {$row['balance_after']}, hitung: {$expected}).";
                }
            }
            $prev = (float) $row['balance_after'];
            $row['external_hash'] = hash('sha256', implode('|', [
                $account->id,
                $row['tanggal'],
                $row['description'],
                $row['branch'] ?? '',
                number_format($row['amount'], 2, '.', ''),
                $row['type'],
                number_format((float) $row['balance_after'], 2, '.', ''),
            ]));
        }
        unset($row);

        if ($balanceErrors > 0) {
            $errors[] = "Ada {$balanceErrors} baris yang saldo berjalannya tidak cocok. Cek file CSV / urutan baris.";
        }
        if ($errors) {
            throw ValidationException::withMessages(['file' => implode(' ', $errors)]);
        }

        $hashes = collect($rows)->pluck('external_hash');
        $existing = BankStatementLine::where('bank_account_id', $account->id)
            ->whereIn('external_hash', $hashes)
            ->pluck('external_hash')
            ->flip()
            ->all();
        $seen = [];
        $duplicateCount = 0;
        foreach ($rows as &$row) {
            $isDuplicate = isset($existing[$row['external_hash']]) || isset($seen[$row['external_hash']]);
            $seen[$row['external_hash']] = true;
            $row['duplicate'] = $isDuplicate;
            if ($isDuplicate) {
                $duplicateCount++;
            }
        }
        unset($row);

        $dates = collect($rows)->pluck('tanggal')->sort()->values();

        return [
            'bank_account_id' => $account->id,
            'bank_account_name' => $account->name,
            'account_no' => $header['account_no'] ?? $account->account_number,
            'account_name' => $header['name'] ?? null,
            'starting_balance' => $starting,
            'ending_balance' => $ending,
            'total_credit' => $totalCredit,
            'total_debit' => $totalDebit,
            'period_start' => $dates->first(),
            'period_end' => $dates->last(),
            'rows_count' => count($rows),
            'duplicate_count' => $duplicateCount,
            'rows' => $rows,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    public function commit(array $preview, BankAccount $account, string $filename, string $fileHash, ?int $userId): BankImportBatch
    {
        if ((int) $preview['bank_account_id'] !== (int) $account->id) {
            throw ValidationException::withMessages(['file' => 'Rekening preview tidak sama dengan rekening yang dipilih.']);
        }

        $already = BankImportBatch::where('bank_account_id', $account->id)
            ->where('file_hash', $fileHash)
            ->exists();
        if ($already) {
            throw ValidationException::withMessages(['file' => 'File CSV ini sudah pernah diimport untuk rekening tersebut.']);
        }

        return DB::transaction(function () use ($preview, $account, $filename, $fileHash, $userId) {
            $lockedAccount = BankAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();

            $batch = BankImportBatch::create([
                'bank_account_id' => $lockedAccount->id,
                'filename' => $filename,
                'file_hash' => $fileHash,
                'account_no' => $preview['account_no'] ?? null,
                'account_name' => $preview['account_name'] ?? null,
                'period_start' => $preview['period_start'] ?? null,
                'period_end' => $preview['period_end'] ?? null,
                'starting_balance' => $preview['starting_balance'] ?? 0,
                'ending_balance' => $preview['ending_balance'] ?? 0,
                'total_credit' => $preview['total_credit'] ?? 0,
                'total_debit' => $preview['total_debit'] ?? 0,
                'duplicate_rows' => (int) ($preview['duplicate_count'] ?? 0),
                'warnings' => $preview['warnings'] ?? [],
                'imported_by' => $userId,
            ]);

            $matchedMutationIds = BankStatementLine::whereNotNull('matched_mutation_id')
                ->pluck('matched_mutation_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $imported = 0;
            $matched = 0;

            foreach ($preview['rows'] as $row) {
                $exists = BankStatementLine::where('bank_account_id', $lockedAccount->id)
                    ->where('external_hash', $row['external_hash'])
                    ->exists();
                if ($exists) {
                    continue;
                }

                $line = BankStatementLine::create([
                    'bank_account_id' => $lockedAccount->id,
                    'bank_import_batch_id' => $batch->id,
                    'tanggal' => $row['tanggal'],
                    'description' => $row['description'],
                    'branch' => $row['branch'],
                    'amount' => $row['amount'],
                    'type' => $row['type'],
                    'balance_after' => $row['balance_after'],
                    'external_hash' => $row['external_hash'],
                    'match_status' => 'unmatched',
                ]);
                $imported++;

                $lineDate = Carbon::parse($line->tanggal);
                $candidates = BankMutation::where('bank_account_id', $lockedAccount->id)
                    ->where('type', $line->type)
                    ->when(!empty($matchedMutationIds), fn ($q) => $q->whereNotIn('id', $matchedMutationIds))
                    ->whereDate('tanggal', '>=', $lineDate->copy()->subDays(3)->toDateString())
                    ->whereDate('tanggal', '<=', $lineDate->copy()->addDays(3)->toDateString())
                    ->get()
                    ->filter(fn (BankMutation $mutation) => abs((float) $mutation->amount - (float) $line->amount) <= 0.01)
                    ->sortBy(fn (BankMutation $mutation) => abs(Carbon::parse($mutation->tanggal)->diffInDays($lineDate)))
                    ->values();

                $mutation = $candidates->first();
                if ($mutation) {
                    $line->matched_mutation_id = $mutation->id;
                    $line->match_status = 'matched';
                    $line->save();
                    $matchedMutationIds[] = (int) $mutation->id;
                    $matched++;
                }
            }

            $batch->update([
                'imported_rows' => $imported,
                'matched_rows' => $matched,
                'unmatched_rows' => $imported - $matched,
            ]);

            return $batch->fresh();
        });
    }

    private function parseAmount(string $value): ?float
    {
        $value = trim($value);
        $value = preg_replace('/^(rp\.?|=)\s*/i', '', $value) ?? $value;
        $value = str_replace(' ', '', $value);
        if ($value === '' || $value === '-') {
            return null;
        }

        if (str_contains($value, ',') && str_contains($value, '.')) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } elseif (str_contains($value, ',')) {
            $value = str_replace(',', '.', $value);
        } elseif (substr_count($value, '.') > 1) {
            $value = str_replace('.', '', $value);
        }

        $value = preg_replace('/[^0-9.\-]/', '', $value) ?? '';
        return is_numeric($value) ? round((float) $value, 2) : null;
    }
}
