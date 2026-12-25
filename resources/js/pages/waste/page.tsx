import { DataTable } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import formatRupiah from '@/helper/formatRupiah';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { FormEvent, useMemo } from 'react';
import Select from 'react-select';

type Bahan = {
    id: number;
    kode: string;
    name: string;
    satuan: string | null;
    stock: number | string;
};

type WasteRow = {
    id: number;
    tanggal: string;
    quantity: number | string;
    unit: string | null;
    total_cost: number | string;
    note: string | null;
    bahan_baku?: Bahan | null;
    user?: { name: string } | null;
};

type Props = {
    wastes: WasteRow[];
    bahanBakus: Bahan[];
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Waste', href: '/waste' }];

const today = () => {
    const date = new Date();
    const offset = date.getTimezoneOffset();
    return new Date(date.getTime() - offset * 60000).toISOString().slice(0, 10);
};

export default function WastePage({ wastes, bahanBakus }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        tanggal: today(),
        bahan_baku_id: '',
        quantity: '',
        note: '',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post('/waste', {
            preserveScroll: true,
            onSuccess: () => reset('bahan_baku_id', 'quantity', 'note'),
        });
    };

    const columns = useMemo<ColumnDef<WasteRow>[]>(
        () => [
            { accessorKey: 'tanggal', header: 'Tanggal' },
            {
                id: 'bahan',
                accessorFn: (row) => (row.bahan_baku ? `${row.bahan_baku.kode} - ${row.bahan_baku.name}` : '-'),
                header: 'Bahan Baku',
            },
            {
                id: 'quantity',
                accessorFn: (row) => `${Number(row.quantity)} ${row.unit ?? ''}`.trim(),
                header: 'Quantity',
            },
            {
                accessorKey: 'total_cost',
                header: 'Biaya Waste',
                cell: ({ getValue }) => formatRupiah(Number(getValue() ?? 0)),
            },
            {
                id: 'user',
                accessorFn: (row) => row.user?.name ?? '-',
                header: 'User',
            },
            {
                accessorKey: 'note',
                header: 'Catatan',
                cell: ({ getValue }) => (getValue() as string) || '-',
            },
        ],
        [],
    );

    const bahanOptions = useMemo(
        () =>
            bahanBakus.map((bahan) => ({
                value: String(bahan.id),
                label: `${bahan.kode} - ${bahan.name} (stok: ${Number(bahan.stock)} ${bahan.satuan ?? ''})`,
            })),
        [bahanBakus],
    );

    const selectedBahan = bahanBakus.find((b) => String(b.id) === String(data.bahan_baku_id));
    const totalCost = wastes.reduce((sum, item) => sum + Number(item.total_cost || 0), 0);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Waste" />
            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">Waste Bahan Baku</h1>
                    <p className="text-sm text-muted-foreground">Catat bahan rusak, tumpah, atau kadaluarsa. Stok bahan akan berkurang.</p>
                </div>

                <form onSubmit={submit} className="space-y-4 rounded-xl border bg-white p-4 shadow-sm dark:bg-gray-900">
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div>
                            <label className="mb-1 block">Tanggal</label>
                            <Input type="date" value={data.tanggal} onChange={(e) => setData('tanggal', e.target.value)} />
                            {errors.tanggal && <p className="text-sm text-red-500">{errors.tanggal}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block">Bahan Baku</label>
                            <Select
                                options={bahanOptions}
                                value={bahanOptions.find((opt) => opt.value === String(data.bahan_baku_id)) ?? null}
                                onChange={(opt) => setData('bahan_baku_id', opt ? opt.value : '')}
                                placeholder="Cari bahan baku..."
                                menuPosition="fixed"
                                isClearable
                            />
                            {errors.bahan_baku_id && <p className="text-sm text-red-500">{errors.bahan_baku_id}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block">Quantity {selectedBahan?.satuan ? `(${selectedBahan.satuan})` : ''}</label>
                            <Input
                                type="number"
                                step="any"
                                min="0"
                                value={data.quantity}
                                onChange={(e) => setData('quantity', e.target.value)}
                                placeholder="Contoh: 100"
                            />
                            {errors.quantity && <p className="text-sm text-red-500">{errors.quantity}</p>}
                        </div>
                        <div className="md:col-span-2">
                            <label className="mb-1 block">Catatan</label>
                            <Textarea
                                value={data.note}
                                onChange={(e) => setData('note', e.target.value)}
                                placeholder="Contoh: tumpah saat produksi"
                            />
                            {errors.note && <p className="text-sm text-red-500">{errors.note}</p>}
                        </div>
                    </div>
                    <div className="flex justify-end">
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Menyimpan...' : 'Catat Waste'}
                        </Button>
                    </div>
                </form>

                <div className="rounded-xl border p-4">
                    <div className="mb-4 text-right font-medium">Total Biaya Waste: {formatRupiah(totalCost)}</div>
                    <DataTable columns={columns} data={wastes} enableSearching filterColumn={['bahan', 'note', 'user']} />
                </div>
            </div>
        </AppLayout>
    );
}
