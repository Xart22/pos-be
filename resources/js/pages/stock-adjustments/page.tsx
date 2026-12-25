import { DataTable } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import formatRupiah from '@/helper/formatRupiah';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { FormEvent, useMemo, useState } from 'react';
import Select from 'react-select';

type Bahan = {
    id: number;
    kode: string;
    name: string;
    satuan?: string | null;
    stock: number | string;
    per_unit?: number | string;
    harga?: number | string;
};

type Adjustment = {
    id: number;
    tanggal: string;
    bahan_baku_id: number;
    system_stock: number | string;
    physical_stock: number | string;
    difference: number | string;
    reason: string;
    user?: { id: number; name: string } | null;
    bahan_baku?: Bahan | null;
    created_at?: string;
};

type Props = {
    adjustments: Adjustment[];
    bahanBakus: Bahan[];
    today: string;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Stock Adjustment', href: '/stock-adjustments' }];

const formatQty = (value: number | string) => Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 3 });

export default function StockAdjustmentsPage({ adjustments, bahanBakus, today }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        tanggal: today,
        bahan_baku_id: '',
        physical_stock: '',
        reason: '',
    });

    const [searchText, setSearchText] = useState('');

    const options = useMemo(
        () =>
            bahanBakus.map((bahan) => ({
                value: bahan.id,
                label: `${bahan.kode} - ${bahan.name} (sistem: ${formatQty(bahan.stock)} ${bahan.satuan ?? ''})`,
            })),
        [bahanBakus],
    );

    const selectedBahan = bahanBakus.find((bahan) => String(bahan.id) === String(data.bahan_baku_id));
    const physical = Number(data.physical_stock || 0);
    const system = Number(selectedBahan?.stock || 0);
    const difference = physical - system;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (!selectedBahan) {
            window.alert('Pilih bahan baku dulu.');
            return;
        }
        if (difference === 0) {
            window.alert('Stok fisik sama dengan stok sistem; tidak ada selisih.');
            return;
        }
        if (!window.confirm(`Sesuaikan stok ${selectedBahan.name} dari ${formatQty(system)} menjadi ${formatQty(physical)}?`)) return;

        post('/stock-adjustments', {
            preserveScroll: true,
            onSuccess: () => {
                setData('tanggal', today);
                reset('bahan_baku_id', 'physical_stock', 'reason');
            },
        });
    };

    const columns = useMemo<ColumnDef<Adjustment>[]>(
        () => [
            { accessorKey: 'tanggal', header: 'Tanggal' },
            {
                id: 'bahan',
                accessorFn: (row) => (row.bahan_baku ? `${row.bahan_baku.kode} - ${row.bahan_baku.name}` : '-'),
                header: 'Bahan Baku',
            },
            {
                accessorKey: 'system_stock',
                header: 'Stok Sistem',
                cell: ({ row }) => (
                    <span>
                        {formatQty(row.original.system_stock)} {row.original.bahan_baku?.satuan ?? ''}
                    </span>
                ),
            },
            {
                accessorKey: 'physical_stock',
                header: 'Stok Fisik',
                cell: ({ row }) => (
                    <span>
                        {formatQty(row.original.physical_stock)} {row.original.bahan_baku?.satuan ?? ''}
                    </span>
                ),
            },
            {
                accessorKey: 'difference',
                header: 'Selisih',
                cell: ({ getValue }) => {
                    const value = Number(getValue() || 0);
                    return (
                        <span className={value < 0 ? 'font-semibold text-red-600' : 'font-semibold text-green-600'}>
                            {value > 0 ? '+' : ''}
                            {formatQty(value)}
                        </span>
                    );
                },
            },
            { accessorKey: 'reason', header: 'Alasan' },
            {
                id: 'user',
                accessorFn: (row) => row.user?.name ?? '-',
                header: 'Dibuat Oleh',
            },
            { accessorKey: 'created_at', header: 'Waktu' },
        ],
        [],
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Stock Adjustment" />
            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">Stock Adjustment</h1>
                    <p className="text-sm text-muted-foreground">
                        Koreksi stok resmi berdasarkan hasil hitung fisik. Perubahan stok langsung tercatat di Stock Movement
                        dengan alasan dan audit log.
                    </p>
                </div>

                <form onSubmit={submit} className="space-y-4 rounded-xl border bg-white p-4 shadow-sm dark:bg-gray-900">
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div>
                            <label className="mb-1 block text-sm font-medium">Tanggal</label>
                            <Input type="date" value={data.tanggal} onChange={(e) => setData('tanggal', e.target.value)} />
                            {errors.tanggal && <p className="text-sm text-red-500">{errors.tanggal}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block text-sm font-medium">Bahan Baku</label>
                            <Select
                                options={options}
                                value={options.find((opt) => String(opt.value) === String(data.bahan_baku_id)) ?? null}
                                onChange={(opt) => setData('bahan_baku_id', opt ? String((opt as { value: number }).value) : '')}
                                onInputChange={(value) => setSearchText(value)}
                                inputValue={searchText}
                                placeholder="Cari bahan baku..."
                                menuPosition="fixed"
                                isClearable
                            />
                            {errors.bahan_baku_id && <p className="text-sm text-red-500">{errors.bahan_baku_id}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block text-sm font-medium">Stok Sistem</label>
                            <Input
                                value={
                                    selectedBahan
                                        ? `${formatQty(selectedBahan.stock)} ${selectedBahan.satuan ?? ''}`
                                        : '-'
                                }
                                readOnly
                                className="bg-muted/60"
                            />
                        </div>
                        <div>
                            <label className="mb-1 block text-sm font-medium">Stok Fisik (Hasil Hitung)</label>
                            <Input
                                type="number"
                                step="any"
                                inputMode="decimal"
                                value={data.physical_stock}
                                onChange={(e) => setData('physical_stock', e.target.value)}
                                placeholder="0"
                            />
                            {errors.physical_stock && <p className="text-sm text-red-500">{errors.physical_stock}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block text-sm font-medium">Selisih</label>
                            <Input
                                value={selectedBahan ? `${difference > 0 ? '+' : ''}${formatQty(difference)}` : '-'}
                                readOnly
                                className={
                                    difference < 0
                                        ? 'bg-red-50 font-semibold text-red-600'
                                        : 'bg-green-50 font-semibold text-green-600'
                                }
                            />
                            <p className="mt-1 text-xs text-muted-foreground">
                                Nilai stok saat ini: {formatRupiah(selectedBahan ? Number(selectedBahan.stock) * (Number(selectedBahan.harga || 0) / Number(selectedBahan.per_unit || 1)) : 0)}
                            </p>
                        </div>
                        <div>
                            <label className="mb-1 block text-sm font-medium">Alasan Penyesuaian</label>
                            <Input
                                value={data.reason}
                                onChange={(e) => setData('reason', e.target.value)}
                                placeholder="Contoh: Hasil stock opname 25 Des, susu tumpah"
                            />
                            {errors.reason && <p className="text-sm text-red-500">{errors.reason}</p>}
                        </div>
                    </div>
                    <div className="flex justify-end">
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Menyimpan...' : 'Simpan Stock Adjustment'}
                        </Button>
                    </div>
                </form>

                <div className="rounded-xl border p-4">
                    <DataTable columns={columns} data={adjustments} enableSearching filterColumn={['bahan', 'reason', 'user']} />
                </div>
            </div>
        </AppLayout>
    );
}
