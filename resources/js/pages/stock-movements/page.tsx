import { DataTable } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { FormEvent, useMemo, useState } from 'react';

type Movement = {
    id: number;
    tanggal: string;
    bahan: string;
    kode: string;
    satuan: string | null;
    type: string;
    quantity: number;
    stock_before: number;
    stock_after: number;
    reference: string;
    note: string | null;
};

type Props = {
    movements: Movement[];
    filters: { type?: string; from?: string; to?: string };
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Stock Movement', href: '/stock-movements' }];

const typeLabel: Record<string, string> = {
    sale: 'Penjualan',
    redeem: 'Redeem',
    purchase: 'Pembelian',
    initial: 'Stok Awal',
    adjustment: 'Penyesuaian',
    waste: 'Waste',
    void: 'Void / Batal',
    return: 'Retur',
};

const formatQty = (value: number) => Number(value).toLocaleString('id-ID', { maximumFractionDigits: 3 });

export default function StockMovementsPage({ movements, filters }: Props) {
    const [type, setType] = useState(filters.type ?? 'all');
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');

    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.get('/stock-movements', {
            type: type === 'all' ? undefined : type,
            from: from || undefined,
            to: to || undefined,
        }, { preserveState: true, replace: true });
    };

    const columns = useMemo<ColumnDef<Movement>[]>(
        () => [
            { accessorKey: 'tanggal', header: 'Tanggal' },
            {
                id: 'bahan',
                accessorFn: (row) => `${row.bahan} (${row.kode})`,
                header: 'Bahan Baku',
            },
            {
                accessorKey: 'type',
                header: 'Tipe',
                cell: ({ getValue }) => {
                    const value = String(getValue() ?? '');
                    const color =
                        value === 'purchase' || value === 'initial' || value === 'void' || value === 'return'
                            ? 'bg-green-100 text-green-800'
                            : value === 'adjustment'
                              ? 'bg-yellow-100 text-yellow-800'
                              : value === 'waste'
                                ? 'bg-orange-100 text-orange-800'
                                : 'bg-red-100 text-red-800';
                    return <span className={`rounded px-2 py-1 text-xs font-medium ${color}`}>{typeLabel[value] ?? value}</span>;
                },
            },
            {
                accessorKey: 'quantity',
                header: 'Qty',
                cell: ({ row }) => (
                    <span className={row.original.quantity < 0 ? 'text-red-600' : 'text-green-600'}>
                        {row.original.quantity > 0 ? '+' : ''}
                        {formatQty(row.original.quantity)} {row.original.satuan ?? ''}
                    </span>
                ),
            },
            {
                accessorKey: 'stock_before',
                header: 'Stok Sebelum',
                cell: ({ getValue }) => formatQty(Number(getValue() ?? 0)),
            },
            {
                accessorKey: 'stock_after',
                header: 'Stok Sesudah',
                cell: ({ getValue }) => formatQty(Number(getValue() ?? 0)),
            },
            { accessorKey: 'reference', header: 'Referensi' },
            { accessorKey: 'note', header: 'Catatan' },
        ],
        [],
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Stock Movement" />
            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">Stock Movement</h1>
                    <p className="text-sm text-muted-foreground">Riwayat keluar-masuk stok bahan baku.</p>
                </div>

                <form onSubmit={submit} className="flex flex-wrap items-end gap-2 rounded-xl border p-4">
                    <div>
                        <label className="mb-1 block text-sm">Tipe</label>
                        <Select value={type} onValueChange={setType}>
                            <SelectTrigger className="w-44">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Semua</SelectItem>
                                <SelectItem value="sale">Penjualan</SelectItem>
                                <SelectItem value="redeem">Redeem</SelectItem>
                                <SelectItem value="purchase">Pembelian</SelectItem>
                                <SelectItem value="initial">Stok Awal</SelectItem>
                                <SelectItem value="adjustment">Penyesuaian</SelectItem>
                                <SelectItem value="waste">Waste</SelectItem>
                                <SelectItem value="void">Void / Batal</SelectItem>
                                <SelectItem value="return">Retur</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div>
                        <label className="mb-1 block text-sm">Dari</label>
                        <Input type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
                    </div>
                    <div>
                        <label className="mb-1 block text-sm">Sampai</label>
                        <Input type="date" value={to} onChange={(e) => setTo(e.target.value)} />
                    </div>
                    <Button type="submit">Terapkan</Button>
                    <Button
                        type="button"
                        variant="secondary"
                        onClick={() => {
                            setType('all');
                            setFrom('');
                            setTo('');
                            router.get('/stock-movements', {}, { preserveState: true, replace: true });
                        }}
                    >
                        Reset
                    </Button>
                </form>

                <div className="rounded-xl border p-4">
                    <DataTable columns={columns} data={movements} enableSearching filterColumn={['bahan', 'type', 'reference', 'note']} />
                </div>
            </div>
        </AppLayout>
    );
}
