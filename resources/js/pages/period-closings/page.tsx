import { DataTable } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { FormEvent, useMemo } from 'react';

type Closing = {
    id: number;
    start_date: string;
    end_date: string;
    note?: string | null;
    closed_by: string;
    created_at?: string;
};

type Props = {
    closings: Closing[];
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Tutup Periode', href: '/period-closings' }];

const monthStart = () => {
    const now = new Date();
    return new Date(now.getFullYear(), now.getMonth(), 1).toISOString().slice(0, 10);
};
const monthEnd = () => {
    const now = new Date();
    return new Date(now.getFullYear(), now.getMonth() + 1, 0).toISOString().slice(0, 10);
};

export default function PeriodClosingsPage({ closings }: Props) {
    const form = useForm({
        start_date: monthStart(),
        end_date: monthEnd(),
        note: '',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (!window.confirm(`Tutup periode ${form.data.start_date} s/d ${form.data.end_date}? Setelah ditutup, transaksi, void, koreksi, cash out, waste, dan stock adjustment di periode ini dikunci.`)) return;
        form.post('/period-closings', {
            preserveScroll: true,
            onSuccess: () => form.reset('note'),
        });
    };

    const unlock = (closing: Closing) => {
        const reason = window.prompt(`Buka kunci periode ${closing.start_date} s/d ${closing.end_date}? Alasan:`, '');
        if (reason === null) return;
        if (!reason.trim()) {
            window.alert('Alasan buka kunci wajib diisi.');
            return;
        }
        router.delete(`/period-closings/${closing.id}`, { data: { reason }, preserveScroll: true });
    };

    const columns = useMemo<ColumnDef<Closing>[]>(
        () => [
            { accessorKey: 'start_date', header: 'Mulai' },
            { accessorKey: 'end_date', header: 'Selesai' },
            { accessorKey: 'note', header: 'Catatan' },
            { accessorKey: 'closed_by', header: 'Ditutup Oleh' },
            { accessorKey: 'created_at', header: 'Waktu Tutup' },
            {
                id: 'actions',
                header: 'Aksi',
                cell: ({ row }) => (
                    <div className="flex flex-wrap gap-2">
                        <Button type="button" size="sm" variant="secondary" asChild>
                            <a href={`/report/${row.original.start_date}/${row.original.end_date}`}>Lihat Snapshot</a>
                        </Button>
                        <Button type="button" size="sm" variant="destructive" onClick={() => unlock(row.original)}>
                            Buka Kunci
                        </Button>
                    </div>
                ),
            },
        ],
        [],
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Tutup Periode" />
            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">Tutup Periode</h1>
                    <p className="text-sm text-muted-foreground">
                        Kunci periode akuntansi. Setelah ditutup, transaksi penjualan, void/refund, koreksi drawer, cash out, waste,
                        kasbon, stock adjustment, settlement, dan mutasi bank dengan tanggal di periode ini ditolak.
                    </p>
                </div>

                <form onSubmit={submit} className="space-y-4 rounded-xl border bg-white p-4 shadow-sm dark:bg-gray-900">
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                        <div>
                            <label className="mb-1 block text-sm font-medium">Tanggal Mulai</label>
                            <Input type="date" value={form.data.start_date} onChange={(e) => form.setData('start_date', e.target.value)} />
                            {form.errors.start_date && <p className="text-sm text-red-500">{form.errors.start_date}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block text-sm font-medium">Tanggal Selesai</label>
                            <Input type="date" value={form.data.end_date} onChange={(e) => form.setData('end_date', e.target.value)} />
                            {form.errors.end_date && <p className="text-sm text-red-500">{form.errors.end_date}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block text-sm font-medium">Catatan</label>
                            <Input value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} placeholder="Opsional" />
                            {form.errors.note && <p className="text-sm text-red-500">{form.errors.note}</p>}
                        </div>
                    </div>
                    <div className="flex justify-end">
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? 'Memproses...' : 'Tutup Periode'}
                        </Button>
                    </div>
                </form>

                <div className="rounded-xl border p-4">
                    <h2 className="mb-3 text-base font-semibold">Periode Terkunci</h2>
                    <DataTable columns={columns} data={closings} enableSearching filterColumn={['start_date', 'end_date', 'note', 'closed_by']} />
                </div>
            </div>
        </AppLayout>
    );
}
