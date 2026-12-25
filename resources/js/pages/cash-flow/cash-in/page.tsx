import { DataTable } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
import { Textarea } from '@/components/ui/textarea';
import formatRupiah from '@/helper/formatRupiah';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { FormEvent, useState } from 'react';

type CashInRow = {
    id: number;
    description: string | null;
    amount: number | string;
    created_at: string;
};

type CashInProps = {
    cashIns: CashInRow[];
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Cash In', href: '/cash-flow/cash-in' }];

export default function CashInPage({ cashIns }: CashInProps) {
    const [editingId, setEditingId] = useState<number | null>(null);
    const { data, setData, post, put, processing, errors, reset } = useForm({
        description: '',
        amount: '',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (editingId) {
            put(`/cash-flow/cash-in/${editingId}`, {
                preserveScroll: true,
                onSuccess: () => {
                    setEditingId(null);
                    reset();
                },
            });
            return;
        }
        post('/cash-flow/cash-in', {
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    };

    const handleEdit = (row: CashInRow) => {
        setEditingId(row.id);
        setData({
            description: row.description ?? '',
            amount: String(row.amount ?? 0),
        });
    };

    const cancelEdit = () => {
        setEditingId(null);
        reset();
    };

    const columns: ColumnDef<CashInRow>[] = [
        { accessorKey: 'created_at', header: 'Tanggal' },
        {
            accessorKey: 'description',
            header: 'Deskripsi',
            cell: ({ getValue }) => (getValue() as string) || '-',
        },
        {
            accessorKey: 'amount',
            header: 'Jumlah',
            cell: ({ getValue }) => formatRupiah(Number(getValue() ?? 0)),
        },
        {
            id: 'actions',
            header: 'Aksi',
            cell: ({ row }) => (
                <div className="flex gap-2">
                    <Button size="sm" className="bg-yellow-500 text-white hover:bg-yellow-600" onClick={() => handleEdit(row.original)}>
                        Edit
                    </Button>
                    <Button
                        size="sm"
                        variant="destructive"
                        onClick={() => {
                            if (confirm('Hapus cash in ini?')) {
                                router.delete(`/cash-flow/cash-in/${row.original.id}`, { preserveScroll: true });
                            }
                        }}
                    >
                        Hapus
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Cash In" />
            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">Cash In</h1>
                    <p className="text-sm text-muted-foreground">Catat pemasukan kas di luar transaksi penjualan.</p>
                </div>

                <form onSubmit={submit} className="space-y-4 rounded-xl border bg-white p-4 shadow-sm dark:bg-gray-900">
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div>
                            <label className="mb-1 block">Jumlah</label>
                            <CurrencyInput
                                value={data.amount}
                                onValueChange={(value) => setData('amount', String(value))}
                                placeholder="Contoh: 50000"
                            />
                            {errors.amount && <p className="text-sm text-red-500">{errors.amount}</p>}
                        </div>
                        <div className="md:col-span-2">
                            <label className="mb-1 block">Deskripsi</label>
                            <Textarea
                                value={data.description}
                                onChange={(e) => setData('description', e.target.value)}
                                placeholder="Keterangan pemasukan"
                            />
                            {errors.description && <p className="text-sm text-red-500">{errors.description}</p>}
                        </div>
                    </div>
                    <div className="flex justify-end gap-2">
                        {editingId && (
                            <Button type="button" variant="secondary" onClick={cancelEdit} disabled={processing}>
                                Batal
                            </Button>
                        )}
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Menyimpan...' : editingId ? 'Update' : 'Simpan'}
                        </Button>
                    </div>
                </form>

                <div className="rounded-xl border p-4">
                    <DataTable columns={columns} data={cashIns} enableSearching filterColumn={['description']} />
                </div>
            </div>
        </AppLayout>
    );
}
