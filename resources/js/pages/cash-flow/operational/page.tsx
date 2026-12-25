import { DataTable } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem, Operational } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { FormEvent, useState } from 'react';
import { columns as baseColumns } from './columns';

type OperationalProps = {
    operationals: Operational[];
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Operational',
        href: '/cash-flow/operational',
    },
];

export default function OperationalPage({ operationals }: OperationalProps) {
    const [editingId, setEditingId] = useState<number | null>(null);
    const { data, setData, post, put, processing, errors, reset } = useForm({
        name: '',
        harga: '',
        deskripsi: '',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const payload = {
            name: data.name,
            harga: Number(data.harga),
            deskripsi: data.deskripsi ?? '',
        };

        if (editingId) {
            put(`/cash-flow/operational/${editingId}`, {
                ...payload,
                preserveScroll: true,
                onSuccess: () => {
                    setEditingId(null);
                    reset();
                },
            });
            return;
        }
        post('/cash-flow/operational', {
            ...payload,
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    };

    const handleEdit = (item: Operational) => {
        setEditingId(item.id);
        setData({
            name: item.name,
            harga: String(item.harga ?? 0),
            deskripsi: item.description ?? '',
        });
    };

    const cancelEdit = () => {
        setEditingId(null);
        reset();
    };

    const columns: ColumnDef<Operational>[] = [
        ...baseColumns,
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
                            if (confirm('Hapus biaya operational ini?')) {
                                router.delete(`/cash-flow/operational/${row.original.id}`, { preserveScroll: true });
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
            <Head title="Operational" />

            <div className="flex flex-col gap-4 p-4">
                <h1 className="text-2xl font-bold">Operational</h1>

                <form onSubmit={submit} className="space-y-4 rounded-xl border bg-white p-4 shadow-sm dark:bg-gray-900">
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div>
                            <label className="mb-1 block">Nama</label>
                            <Input value={data.name} onChange={(e) => setData('name', e.target.value)} placeholder="Contoh: Listrik" />
                            {errors.name && <p className="text-sm text-red-500">{errors.name}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block">Harga</label>
                            <CurrencyInput
                                value={data.harga}
                                onValueChange={(value) => setData('harga', String(value))}
                                placeholder="Contoh: 50000"
                            />
                            {errors.harga && <p className="text-sm text-red-500">{errors.harga}</p>}
                        </div>
                        <div className="md:col-span-2">
                            <label className="mb-1 block">Deskripsi</label>
                            <Textarea
                                value={data.deskripsi}
                                onChange={(e) => setData('deskripsi', e.target.value)}
                                placeholder="Opsional: keterangan biaya"
                            />
                            {errors.deskripsi && <p className="text-sm text-red-500">{errors.deskripsi}</p>}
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

                <div className="rounded-xl border border-border p-4">
                    <div className="mb-4 text-right font-medium">
                        Total:{' '}
                        {operationals
                            .reduce((sum, item) => sum + Number(item.harga), 0)
                            .toLocaleString('id-ID', { style: 'currency', currency: 'IDR' })}
                    </div>
                    <DataTable columns={columns} data={operationals} enableSearching filterColumn={['name', 'description']} />
                </div>
            </div>
        </AppLayout>
    );
}
