import { DataTable } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { FormEvent, useMemo } from 'react';

type PreviewRow = {
    row_no: number;
    tanggal: string;
    description: string;
    branch?: string | null;
    amount: number;
    type: 'credit' | 'debit';
    balance_after: number;
    duplicate?: boolean;
};

type Preview = {
    bank_account_id: number;
    bank_account_name: string;
    filename: string;
    account_no?: string | null;
    account_name?: string | null;
    starting_balance: number;
    ending_balance: number;
    total_credit: number;
    total_debit: number;
    period_start?: string | null;
    period_end?: string | null;
    rows_count: number;
    duplicate_count: number;
    rows: PreviewRow[];
    rows_shown?: number;
    warnings: string[];
};

type Batch = {
    id: number;
    created_at?: string;
    bank_account: string;
    filename: string;
    period_start?: string | null;
    period_end?: string | null;
    starting_balance: number;
    ending_balance: number;
    total_credit: number;
    total_debit: number;
    imported_rows: number;
    matched_rows: number;
    unmatched_rows: number;
    duplicate_rows: number;
    ledger_balance: number;
    difference: number;
    warnings: string[];
};

type StatementLine = {
    id: number;
    tanggal: string;
    bank_account: string;
    description: string;
    branch?: string | null;
    amount: number;
    type: 'credit' | 'debit';
    balance_after?: number | null;
    match_status: string;
    matched_mutation?: string | null;
};

type Props = {
    accounts: { id: number; name: string; account_number?: string | null; current_balance: number | string }[];
    batches: Batch[];
    lines: StatementLine[];
    preview: Preview | null;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Import Mutasi Bank', href: '/cash-flow/bank-imports' }];

const money = (value: number | string | null | undefined) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(value || 0));

export default function BankImportsPage({ accounts, batches, lines, preview }: Props) {
    const form = useForm<{ bank_account_id: string; file: File | null }>({
        bank_account_id: accounts[0] ? String(accounts[0].id) : '',
        file: null,
    });

    const submitPreview = (e: FormEvent) => {
        e.preventDefault();
        if (!form.data.bank_account_id) {
            window.alert('Pilih rekening bank dulu.');
            return;
        }
        if (!form.data.file) {
            window.alert('Pilih file CSV mutasi rekening.');
            return;
        }
        form.post('/cash-flow/bank-imports/preview', {
            forceFormData: true,
            preserveScroll: true,
        });
    };

    const commit = () => {
        if (!window.confirm('Konfirmasi import mutasi ini? Baris yang sudah pernah masuk akan dilewati.')) return;
        router.post('/cash-flow/bank-imports/commit', {}, { preserveScroll: true });
    };

    const cancel = () => {
        router.post('/cash-flow/bank-imports/cancel', {}, { preserveScroll: true });
    };

    const lineColumns = useMemo<ColumnDef<StatementLine>[]>(
        () => [
            { accessorKey: 'tanggal', header: 'Tanggal' },
            { accessorKey: 'bank_account', header: 'Rekening' },
            {
                id: 'description',
                accessorFn: (row) => row.description,
                header: 'Deskripsi',
                cell: ({ row }) => (
                    <div className="max-w-[420px]">
                        <div className="text-sm">{row.original.description}</div>
                        {row.original.branch && (
                            <div className="text-xs text-muted-foreground">Branch: {row.original.branch}</div>
                        )}
                    </div>
                ),
            },
            {
                accessorKey: 'type',
                header: 'Tipe',
                cell: ({ getValue }) => {
                    const type = String(getValue());
                    return (
                        <span className={`rounded px-2 py-1 text-xs font-medium ${type === 'credit' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'}`}>
                            {type === 'credit' ? 'Masuk (CR)' : 'Keluar (DB)'}
                        </span>
                    );
                },
            },
            { accessorKey: 'amount', header: 'Nominal', cell: ({ getValue }) => money(getValue() as number) },
            { accessorKey: 'balance_after', header: 'Saldo Setelah', cell: ({ getValue }) => money(getValue() as number | null) },
            {
                accessorKey: 'match_status',
                header: 'Status',
                cell: ({ row }) => (
                    <span className={`rounded px-2 py-1 text-xs font-medium ${row.original.match_status === 'matched' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800'}`}>
                        {row.original.match_status === 'matched' ? 'Cocok' : 'Belum Cocok'}
                    </span>
                ),
            },
            {
                id: 'matched_mutation',
                accessorFn: (row) => row.matched_mutation ?? '-',
                header: 'Cocok dengan Mutasi Internal',
            },
        ],
        [],
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Import Mutasi Bank" />
            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">Import Mutasi Bank (CSV)</h1>
                    <p className="text-sm text-muted-foreground">
                        Import rekening koran BCA format CSV. Sistem memvalidasi saldo berjalan, saldo awal/akhir, total kredit/debit,
                        mendeteksi duplikat, lalu mencocokkan otomatis dengan mutasi internal (Settlement QRIS/Transfer, Cash Out Debit,
                        mutasi manual). Import tidak membuat jurnal otomatis; baris yang belum cocok ditandai <b>Belum Cocok</b>.
                    </p>
                </div>

                <form onSubmit={submitPreview} className="space-y-4 rounded-xl border bg-white p-4 shadow-sm dark:bg-gray-900">
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                        <div>
                            <label className="mb-1 block text-sm font-medium">Rekening Tujuan</label>
                            <select
                                className="h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                value={form.data.bank_account_id}
                                onChange={(e) => form.setData('bank_account_id', e.target.value)}
                            >
                                <option value="">Pilih rekening</option>
                                {accounts.map((account) => (
                                    <option key={account.id} value={account.id}>
                                        {account.name}
                                        {account.account_number ? ` (${account.account_number})` : ''}
                                    </option>
                                ))}
                            </select>
                            {form.errors.bank_account_id && <p className="text-sm text-red-500">{form.errors.bank_account_id}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block text-sm font-medium">File CSV Rekening Koran</label>
                            <input
                                type="file"
                                accept=".csv,text/csv,text/plain"
                                className="block w-full rounded-md border px-3 py-2 text-sm"
                                onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                            />
                            {form.errors.file && <p className="text-sm text-red-500">{form.errors.file}</p>}
                        </div>
                        <div className="flex items-end">
                            <Button type="submit" disabled={form.processing} className="w-full">
                                {form.processing ? 'Membaca CSV...' : 'Preview Import'}
                            </Button>
                        </div>
                    </div>
                </form>

                {preview && (
                    <div className="space-y-4 rounded-xl border border-blue-300 bg-blue-50/50 p-4 dark:border-blue-800 dark:bg-blue-950/30">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 className="text-base font-bold">Preview Import</h2>
                                <p className="text-sm text-muted-foreground">
                                    {preview.filename} • {preview.bank_account_name}
                                    {preview.account_no ? ` (${preview.account_no})` : ''}
                                    {preview.account_name ? ` • ${preview.account_name}` : ''}
                                </p>
                            </div>
                            <div className="flex gap-2">
                                <Button type="button" variant="secondary" onClick={cancel}>
                                    Batal
                                </Button>
                                <Button type="button" onClick={commit}>
                                    Konfirmasi Import
                                </Button>
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7">
                            <div className="rounded-lg border bg-card p-3">
                                <p className="text-xs text-muted-foreground">Periode</p>
                                <p className="text-sm font-semibold">
                                    {preview.period_start} s/d {preview.period_end}
                                </p>
                            </div>
                            <div className="rounded-lg border bg-card p-3">
                                <p className="text-xs text-muted-foreground">Saldo Awal</p>
                                <p className="text-sm font-semibold">{money(preview.starting_balance)}</p>
                            </div>
                            <div className="rounded-lg border bg-card p-3">
                                <p className="text-xs text-muted-foreground">Total Kredit</p>
                                <p className="text-sm font-semibold text-green-700">{money(preview.total_credit)}</p>
                            </div>
                            <div className="rounded-lg border bg-card p-3">
                                <p className="text-xs text-muted-foreground">Total Debet</p>
                                <p className="text-sm font-semibold text-red-600">{money(preview.total_debit)}</p>
                            </div>
                            <div className="rounded-lg border bg-card p-3">
                                <p className="text-xs text-muted-foreground">Saldo Akhir</p>
                                <p className="text-sm font-semibold">{money(preview.ending_balance)}</p>
                            </div>
                            <div className="rounded-lg border bg-card p-3">
                                <p className="text-xs text-muted-foreground">Baris</p>
                                <p className="text-sm font-semibold">
                                    {preview.rows_count} ({preview.duplicate_count} duplikat)
                                </p>
                            </div>
                            <div className="rounded-lg border bg-card p-3">
                                <p className="text-xs text-muted-foreground">Saldo Ledger Sistem</p>
                                <p className="text-sm font-semibold">
                                    {money(accounts.find((a) => a.id === preview.bank_account_id)?.current_balance)}
                                </p>
                            </div>
                        </div>

                        {preview.warnings.length > 0 && (
                            <div className="rounded-lg bg-yellow-50 p-3 text-sm text-yellow-800 dark:bg-yellow-950 dark:text-yellow-200">
                                {preview.warnings.map((warning, idx) => (
                                    <div key={idx}>• {warning}</div>
                                ))}
                            </div>
                        )}

                        <div className="overflow-x-auto rounded-lg border bg-card">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/60 text-left">
                                    <tr>
                                        <th className="px-3 py-2">No</th>
                                        <th className="px-3 py-2">Tanggal</th>
                                        <th className="px-3 py-2">Deskripsi</th>
                                        <th className="px-3 py-2">Tipe</th>
                                        <th className="px-3 py-2 text-right">Nominal</th>
                                        <th className="px-3 py-2 text-right">Saldo</th>
                                        <th className="px-3 py-2">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {preview.rows.map((row) => (
                                        <tr key={row.row_no} className="border-t">
                                            <td className="px-3 py-2 text-xs text-muted-foreground">{row.row_no}</td>
                                            <td className="px-3 py-2">{row.tanggal}</td>
                                            <td className="max-w-[420px] px-3 py-2 text-xs">{row.description}</td>
                                            <td className="px-3 py-2">{row.type === 'credit' ? 'CR' : 'DB'}</td>
                                            <td className="px-3 py-2 text-right">{money(row.amount)}</td>
                                            <td className="px-3 py-2 text-right">{money(row.balance_after)}</td>
                                            <td className="px-3 py-2">
                                                {row.duplicate ? (
                                                    <span className="rounded bg-gray-100 px-2 py-1 text-xs text-gray-700">Duplikat (skip)</span>
                                                ) : (
                                                    <span className="rounded bg-green-100 px-2 py-1 text-xs text-green-800">Baru</span>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            {preview.rows_count > (preview.rows_shown ?? preview.rows.length) && (
                                <p className="px-3 py-2 text-xs text-muted-foreground">
                                    Menampilkan {preview.rows_shown ?? preview.rows.length} dari {preview.rows_count} baris. Semua baris tetap
                                    diproses saat konfirmasi.
                                </p>
                            )}
                        </div>
                    </div>
                )}

                <div className="rounded-xl border p-4">
                    <h2 className="mb-3 text-base font-semibold">Riwayat Import</h2>
                    <div className="w-full overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/60 text-left">
                                <tr>
                                    <th className="px-3 py-2">Waktu</th>
                                    <th className="px-3 py-2">Rekening</th>
                                    <th className="px-3 py-2">File</th>
                                    <th className="px-3 py-2">Periode</th>
                                    <th className="px-3 py-2 text-right">Kredit</th>
                                    <th className="px-3 py-2 text-right">Debet</th>
                                    <th className="px-3 py-2 text-right">Saldo Akhir</th>
                                    <th className="px-3 py-2 text-right">Saldo Ledger</th>
                                    <th className="px-3 py-2 text-right">Selisih</th>
                                    <th className="px-3 py-2">Baris (Masuk/Cocok/Belum/Dup)</th>
                                </tr>
                            </thead>
                            <tbody>
                                {batches.length === 0 && (
                                    <tr>
                                        <td colSpan={10} className="px-3 py-6 text-center text-muted-foreground">
                                            Belum ada import mutasi.
                                        </td>
                                    </tr>
                                )}
                                {batches.map((batch) => (
                                    <tr key={batch.id} className="border-t">
                                        <td className="px-3 py-2 text-xs">{batch.created_at}</td>
                                        <td className="px-3 py-2">{batch.bank_account}</td>
                                        <td className="px-3 py-2 text-xs">{batch.filename}</td>
                                        <td className="px-3 py-2 text-xs">
                                            {batch.period_start} s/d {batch.period_end}
                                        </td>
                                        <td className="px-3 py-2 text-right">{money(batch.total_credit)}</td>
                                        <td className="px-3 py-2 text-right">{money(batch.total_debit)}</td>
                                        <td className="px-3 py-2 text-right">{money(batch.ending_balance)}</td>
                                        <td className="px-3 py-2 text-right">{money(batch.ledger_balance)}</td>
                                        <td className={`px-3 py-2 text-right font-semibold ${Math.abs(batch.difference) > 0.01 ? 'text-red-600' : 'text-green-600'}`}>
                                            {money(batch.difference)}
                                        </td>
                                        <td className="px-3 py-2 text-xs">
                                            {batch.imported_rows}/{batch.matched_rows}/{batch.unmatched_rows}/{batch.duplicate_rows}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="rounded-xl border p-4">
                    <h2 className="mb-1 text-base font-semibold">Mutasi Rekening Terimport</h2>
                    <p className="mb-3 text-xs text-muted-foreground">
                        Baris berstatus <b>Belum Cocok</b> belum ada pasangan mutasi internal (misal biaya admin, bunga, transfer pribadi,
                        atau transaksi yang belum dicatat di sistem). Gunakan halaman Rekening & Bank untuk membuat mutasi manual/koreksi
                        bila perlu.
                    </p>
                    <DataTable columns={lineColumns} data={lines} enableSearching filterColumn={['bank_account', 'description', 'type', 'match_status']} />
                </div>
            </div>
        </AppLayout>
    );
}
