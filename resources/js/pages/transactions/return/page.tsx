import { DataTable } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import formatRupiah from '@/helper/formatRupiah';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { FormEvent, useMemo, useState } from 'react';

type Detail = {
    id: number;
    menu: string;
    variant: string;
    quantity: number;
    returned_qty: number;
    remaining_qty: number;
    unit_price: number;
    net_unit_price: number;
};

type ReturnHistory = {
    id: number;
    tanggal: string;
    refund_method: string;
    bank_account?: string | null;
    total_refund: number;
    hpp_reversed: number;
    reason: string;
    user: string;
    items: { detail_id: number; quantity: number; amount: number; restock: boolean }[];
};

type Props = {
    transaction: {
        id: number;
        order_id: string;
        payment_method: string;
        sub_total: number;
        discount: number;
        total_price: number;
        paid_at: string;
        is_redeem: boolean;
        status: string;
    };
    details: Detail[];
    history: ReturnHistory[];
    bankAccounts: { id: number; name: string; type: string }[];
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Retur Transaksi', href: '/transactions' }];

export default function TransactionReturnPage({ transaction, details, history, bankAccounts }: Props) {
    const [quantities, setQuantities] = useState<Record<number, string>>({});
    const [restock, setRestock] = useState<Record<number, boolean>>(
        Object.fromEntries(details.map((detail) => [detail.id, true])),
    );
    const [refundMethod, setRefundMethod] = useState<'Cash' | 'Transfer'>('Cash');
    const [bankAccountId, setBankAccountId] = useState('');
    const [reason, setReason] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const selectedItems = details
        .map((detail) => {
            const qty = Math.min(detail.remaining_qty, Math.max(0, parseInt(quantities[detail.id] || '0', 10) || 0));
            return { ...detail, return_qty: qty, restock: restock[detail.id] !== false };
        })
        .filter((detail) => detail.return_qty > 0);

    const totalRefund = selectedItems.reduce((sum, detail) => sum + detail.net_unit_price * detail.return_qty, 0);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (selectedItems.length === 0) {
            window.alert('Isi quantity retur minimal satu item.');
            return;
        }
        if (!reason.trim()) {
            window.alert('Alasan retur wajib diisi.');
            return;
        }
        if (refundMethod === 'Transfer' && !bankAccountId) {
            window.alert('Pilih rekening bank untuk refund Transfer.');
            return;
        }
        if (
            !window.confirm(
                `Proses retur ${selectedItems.length} item dengan refund ${formatRupiah(totalRefund)} via ${refundMethod}?`,
            )
        ) {
            return;
        }

        setProcessing(true);
        setErrors({});
        router.post(
            `/transactions/${transaction.id}/return`,
            {
                refund_method: refundMethod,
                bank_account_id: refundMethod === 'Transfer' ? Number(bankAccountId) : null,
                reason,
                items: selectedItems.map((detail) => ({
                    transaction_detail_id: detail.id,
                    quantity: detail.return_qty,
                    restock: detail.restock,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setQuantities({});
                    setReason('');
                    setBankAccountId('');
                    setRefundMethod('Cash');
                },
                onError: (err) => setErrors(err as Record<string, string>),
                onFinish: () => setProcessing(false),
            },
        );
    };

    const historyColumns = useMemo<ColumnDef<ReturnHistory>[]>(
        () => [
            { accessorKey: 'tanggal', header: 'Tanggal' },
            {
                accessorKey: 'refund_method',
                header: 'Refund',
                cell: ({ row }) => (
                    <span>
                        {row.original.refund_method}
                        {row.original.bank_account ? ` - ${row.original.bank_account}` : ''}
                    </span>
                ),
            },
            { accessorKey: 'total_refund', header: 'Total Refund', cell: ({ getValue }) => formatRupiah(Number(getValue() || 0)) },
            { accessorKey: 'hpp_reversed', header: 'HPP Dibalikkan', cell: ({ getValue }) => formatRupiah(Number(getValue() || 0)) },
            { accessorKey: 'reason', header: 'Alasan' },
            { accessorKey: 'user', header: 'Admin' },
        ],
        [],
    );

    const cannotReturn = transaction.status === 'CANCEL' || transaction.is_redeem;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Retur Transaksi" />
            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">Retur / Refund Sebagian</h1>
                    <p className="text-sm text-muted-foreground">
                        Transaksi <b>{transaction.order_id}</b> • {transaction.payment_method} • {formatRupiah(transaction.total_price)} •{' '}
                        {transaction.paid_at}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        Retur mengurangi omset & HPP di periode retur (adjustment period), bukan mengubah snapshot periode lama. Restock
                        mengembalikan stok bahan & HPP; non-restock tidak mengembalikan stok/HPP.
                    </p>
                </div>

                {cannotReturn ? (
                    <div className="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-900 dark:bg-red-950 dark:text-red-200">
                        {transaction.status === 'CANCEL'
                            ? 'Transaksi sudah dibatalkan (void), tidak bisa diretur.'
                            : 'Transaksi redeem tidak bisa diretur.'}
                    </div>
                ) : (
                    <form onSubmit={submit} className="space-y-4 rounded-xl border bg-white p-4 shadow-sm dark:bg-gray-900">
                        <div className="w-full overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/60 text-left">
                                    <tr>
                                        <th className="px-3 py-2">Menu</th>
                                        <th className="px-3 py-2">Varian</th>
                                        <th className="px-3 py-2 text-right">Qty Beli</th>
                                        <th className="px-3 py-2 text-right">Sudah Retur</th>
                                        <th className="px-3 py-2 text-right">Sisa</th>
                                        <th className="px-3 py-2 text-right">Harga Net / Unit</th>
                                        <th className="px-3 py-2">Qty Retur</th>
                                        <th className="px-3 py-2">Restock?</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {details.map((detail) => (
                                        <tr key={detail.id} className="border-t">
                                            <td className="px-3 py-2 font-medium">{detail.menu}</td>
                                            <td className="px-3 py-2 text-xs text-muted-foreground">{detail.variant || '-'}</td>
                                            <td className="px-3 py-2 text-right">{detail.quantity}</td>
                                            <td className="px-3 py-2 text-right">{detail.returned_qty}</td>
                                            <td className="px-3 py-2 text-right font-semibold">{detail.remaining_qty}</td>
                                            <td className="px-3 py-2 text-right">{formatRupiah(detail.net_unit_price)}</td>
                                            <td className="px-3 py-2">
                                                <Input
                                                    type="number"
                                                    min={0}
                                                    max={detail.remaining_qty}
                                                    disabled={detail.remaining_qty <= 0}
                                                    value={quantities[detail.id] ?? ''}
                                                    onChange={(e) =>
                                                        setQuantities((prev) => ({
                                                            ...prev,
                                                            [detail.id]: e.target.value,
                                                        }))
                                                    }
                                                    className="w-24"
                                                    placeholder="0"
                                                />
                                            </td>
                                            <td className="px-3 py-2">
                                                <label className="flex items-center gap-2 text-xs">
                                                    <input
                                                        type="checkbox"
                                                        disabled={detail.remaining_qty <= 0}
                                                        checked={restock[detail.id] !== false}
                                                        onChange={(e) =>
                                                            setRestock((prev) => ({
                                                                ...prev,
                                                                [detail.id]: e.target.checked,
                                                            }))
                                                        }
                                                    />
                                                    Kembali ke stok
                                                </label>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                            <div>
                                <label className="mb-1 block text-sm font-medium">Metode Refund</label>
                                <select
                                    className="h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                    value={refundMethod}
                                    onChange={(e) => setRefundMethod(e.target.value as 'Cash' | 'Transfer')}
                                >
                                    <option value="Cash">Cash (dari drawer aktif)</option>
                                    <option value="Transfer">Transfer (dari rekening bank)</option>
                                </select>
                                {errors.refund_method && <p className="text-sm text-red-500">{errors.refund_method}</p>}
                            </div>
                            {refundMethod === 'Transfer' && (
                                <div>
                                    <label className="mb-1 block text-sm font-medium">Rekening Bank</label>
                                    <select
                                        className="h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                        value={bankAccountId}
                                        onChange={(e) => setBankAccountId(e.target.value)}
                                    >
                                        <option value="">Pilih rekening</option>
                                        {bankAccounts.map((account) => (
                                            <option key={account.id} value={account.id}>
                                                {account.name} ({account.type})
                                            </option>
                                        ))}
                                    </select>
                                    {errors.bank_account_id && <p className="text-sm text-red-500">{errors.bank_account_id}</p>}
                                </div>
                            )}
                            <div className="md:col-span-2">
                                <label className="mb-1 block text-sm font-medium">Alasan Retur</label>
                                <Input
                                    value={reason}
                                    onChange={(e) => setReason(e.target.value)}
                                    placeholder="Contoh: Salah pesanan / produk tidak sesuai"
                                />
                                {errors.reason && <p className="text-sm text-red-500">{errors.reason}</p>}
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-muted/40 px-4 py-3">
                            <div className="text-sm">
                                Item diretur: <b>{selectedItems.length}</b> • Estimasi Refund: <b>{formatRupiah(totalRefund)}</b>
                                <span className="ml-2 text-xs text-muted-foreground">(HPP dibalikkan hanya untuk item restock; dihitung server)</span>
                            </div>
                            <Button type="submit" disabled={processing || selectedItems.length === 0}>
                                {processing ? 'Memproses...' : 'Proses Retur'}
                            </Button>
                        </div>
                        {Object.keys(errors).length > 0 && (
                            <p className="text-sm text-red-500">{Object.values(errors)[0]}</p>
                        )}
                    </form>
                )}

                <div className="rounded-xl border p-4">
                    <h2 className="mb-3 text-base font-semibold">Riwayat Retur Transaksi Ini</h2>
                    <DataTable columns={historyColumns} data={history} enableSearching />
                </div>
            </div>
        </AppLayout>
    );
}
