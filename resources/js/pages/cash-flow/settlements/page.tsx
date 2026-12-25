import { DataTable } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
import { Input } from '@/components/ui/input';
import formatRupiah from '@/helper/formatRupiah';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { FormEvent, useMemo, useState } from 'react';

type Unsettled = {
    id: number;
    order_id: string;
    paid_at: string;
    payment_method: string;
    total_price: number;
    customer_name?: string | null;
};

type Settlement = {
    id: number;
    tanggal: string;
    bank_account: string;
    gross_amount: number;
    fee_amount: number;
    net_amount: number;
    note?: string | null;
    items_count: number;
    created_at?: string;
};

type Props = {
    unsettled: Unsettled[];
    settlements: Settlement[];
    accounts: { id: number; name: string; type: string }[];
    today: string;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Settlement', href: '/cash-flow/settlements' }];

export default function SettlementsPage({ unsettled, settlements, accounts, today }: Props) {
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [bankAccountId, setBankAccountId] = useState('');
    const [tanggal, setTanggal] = useState(today);
    const [fee, setFee] = useState<number>(0);
    const [note, setNote] = useState('');
    const [processing, setProcessing] = useState(false);

    const selectedRows = useMemo(() => unsettled.filter((trx) => selectedIds.includes(trx.id)), [unsettled, selectedIds]);
    const gross = selectedRows.reduce((sum, trx) => sum + Number(trx.total_price || 0), 0);
    const feeValue = Number(fee || 0);
    const net = Math.max(0, gross - feeValue);

    const toggle = (id: number) => {
        setSelectedIds((prev) => (prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]));
    };

    const toggleAll = () => {
        if (selectedIds.length === unsettled.length) setSelectedIds([]);
        else setSelectedIds(unsettled.map((trx) => trx.id));
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (selectedIds.length === 0) {
            window.alert('Pilih minimal satu transaksi.');
            return;
        }
        if (!bankAccountId) {
            window.alert('Pilih rekening tujuan settlement.');
            return;
        }
        if (feeValue > gross) {
            window.alert('Biaya settlement melebihi total bruto.');
            return;
        }
        if (!window.confirm(`Settle ${selectedIds.length} transaksi? Bruto ${formatRupiah(gross)}, fee ${formatRupiah(feeValue)}, net ${formatRupiah(net)}.`)) return;

        router.post(
            '/cash-flow/settlements',
            {
                transaction_ids: selectedIds,
                bank_account_id: Number(bankAccountId),
                tanggal,
                fee_amount: feeValue,
                note,
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => {
                    setSelectedIds([]);
                    setFee(0);
                    setNote('');
                },
            },
        );
    };

    const historyColumns = useMemo<ColumnDef<Settlement>[]>(
        () => [
            { accessorKey: 'tanggal', header: 'Tanggal' },
            { accessorKey: 'bank_account', header: 'Rekening' },
            { accessorKey: 'items_count', header: 'Jml Trx' },
            {
                accessorKey: 'gross_amount',
                header: 'Bruto',
                cell: ({ getValue }) => formatRupiah(Number(getValue() || 0)),
            },
            {
                accessorKey: 'fee_amount',
                header: 'Fee / MDR',
                cell: ({ getValue }) => formatRupiah(Number(getValue() || 0)),
            },
            {
                accessorKey: 'net_amount',
                header: 'Net Masuk',
                cell: ({ getValue }) => <span className="font-semibold">{formatRupiah(Number(getValue() || 0))}</span>,
            },
            { accessorKey: 'note', header: 'Catatan' },
        ],
        [],
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Settlement" />
            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">Settlement QRIS & Transfer</h1>
                    <p className="text-sm text-muted-foreground">
                        Tandai transaksi QRIS/Transfer yang sudah masuk rekening. Sistem mencatat fee/MDR sebagai biaya dan menambah saldo
                        rekening sebesar net (bruto - fee). Transaksi yang sudah di-settle tidak bisa di-settle ulang.
                    </p>
                </div>

                <form onSubmit={submit} className="space-y-4 rounded-xl border bg-white p-4 shadow-sm dark:bg-gray-900">
                    <div className="flex flex-wrap items-end gap-3">
                        <div>
                            <label className="mb-1 block text-sm">Rekening Tujuan</label>
                            <select
                                className="h-9 w-full min-w-[220px] rounded-md border bg-transparent px-3 text-sm"
                                value={bankAccountId}
                                onChange={(e) => setBankAccountId(e.target.value)}
                            >
                                <option value="">Pilih rekening</option>
                                {accounts.map((account) => (
                                    <option key={account.id} value={account.id}>
                                        {account.name}
                                    </option>
                                ))}
                            </select>
                            {accounts.length === 0 && (
                                <p className="mt-1 text-xs text-red-500">Belum ada rekening. Tambah di menu Rekening & Bank.</p>
                            )}
                        </div>
                        <div>
                            <label className="mb-1 block text-sm">Tanggal Settlement</label>
                            <Input type="date" value={tanggal} onChange={(e) => setTanggal(e.target.value)} />
                        </div>
                        <div>
                            <label className="mb-1 block text-sm">Fee / MDR</label>
                            <CurrencyInput value={fee} onValueChange={(value) => setFee(Number(value))} placeholder="0" />
                        </div>
                        <div className="min-w-[240px] flex-1">
                            <label className="mb-1 block text-sm">Catatan</label>
                            <Input value={note} onChange={(e) => setNote(e.target.value)} placeholder="Opsional" />
                        </div>
                    </div>

                    <div className="w-full overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/60 text-left">
                                <tr>
                                    <th className="px-3 py-2">
                                        <input
                                            type="checkbox"
                                            checked={unsettled.length > 0 && selectedIds.length === unsettled.length}
                                            onChange={toggleAll}
                                        />
                                    </th>
                                    <th className="px-3 py-2">Waktu Bayar</th>
                                    <th className="px-3 py-2">Order</th>
                                    <th className="px-3 py-2">Metode</th>
                                    <th className="px-3 py-2">Customer</th>
                                    <th className="px-3 py-2 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                {unsettled.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="px-3 py-6 text-center text-muted-foreground">
                                            Tidak ada transaksi QRIS/Transfer yang belum di-settle.
                                        </td>
                                    </tr>
                                )}
                                {unsettled.map((trx) => (
                                    <tr key={trx.id} className="border-t">
                                        <td className="px-3 py-2">
                                            <input type="checkbox" checked={selectedIds.includes(trx.id)} onChange={() => toggle(trx.id)} />
                                        </td>
                                        <td className="px-3 py-2">{trx.paid_at}</td>
                                        <td className="px-3 py-2 font-mono text-xs">{trx.order_id}</td>
                                        <td className="px-3 py-2">{trx.payment_method}</td>
                                        <td className="px-3 py-2">{trx.customer_name || '-'}</td>
                                        <td className="px-3 py-2 text-right font-semibold">{formatRupiah(trx.total_price)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-muted/40 px-4 py-3">
                        <div className="text-sm">
                            Dipilih: <b>{selectedIds.length}</b> transaksi • Bruto: <b>{formatRupiah(gross)}</b> • Fee:{' '}
                            <b>{formatRupiah(feeValue)}</b> • Net Masuk Rekening: <b>{formatRupiah(net)}</b>
                        </div>
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Memproses...' : 'Settle Terpilih'}
                        </Button>
                    </div>
                </form>

                <div className="rounded-xl border p-4">
                    <h2 className="mb-3 text-base font-semibold">Riwayat Settlement</h2>
                    <DataTable columns={historyColumns} data={settlements} enableSearching filterColumn={['bank_account', 'note']} />
                </div>
            </div>
        </AppLayout>
    );
}
