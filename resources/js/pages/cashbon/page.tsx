import { DataTable } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import formatRupiah from '@/helper/formatRupiah';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { useMemo } from 'react';

type CashbonRow = {
    id: number;
    kode: string;
    tanggal: string;
    jumlah: number | string;
    source?: 'Cash' | 'Transfer' | string | null;
    bank_account?: { id: number; name: string } | null;
    status: 'Diajukan' | 'Disetujui' | 'Ditolak' | 'Dibatalkan';
    keterangan: string | null;
    user?: { name: string; nip: string | number } | null;
};

type CashbonPageProps = {
    cashbons: CashbonRow[];
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Kasbon', href: '/cashbon' }];

const statusClass: Record<string, string> = {
    Diajukan: 'bg-yellow-100 text-yellow-800',
    Disetujui: 'bg-green-100 text-green-800',
    Ditolak: 'bg-red-100 text-red-800',
    Dibatalkan: 'bg-gray-100 text-gray-800',
};

export default function CashbonPage({ cashbons }: CashbonPageProps) {
    const columns = useMemo<ColumnDef<CashbonRow>[]>(
        () => [
            {
                accessorKey: 'kode',
                header: 'Kode',
            },
            {
                accessorKey: 'tanggal',
                header: 'Tanggal',
            },
            {
                id: 'karyawan',
                accessorFn: (row) => (row.user ? `${row.user.name} (${row.user.nip})` : '-'),
                header: 'Karyawan',
            },
            {
                accessorKey: 'jumlah',
                header: 'Jumlah',
                cell: ({ getValue }) => formatRupiah(Number(getValue() ?? 0)),
            },
            {
                accessorKey: 'source',
                header: 'Diterima',
                cell: ({ row, getValue }) => {
                    const source = String(getValue() ?? 'Cash');
                    return (
                        <span
                            className={`rounded px-2 py-1 text-xs font-medium ${source === 'Transfer' ? 'bg-blue-100 text-blue-800' : 'bg-green-100 text-green-800'}`}
                        >
                            {source}
                            {source === 'Transfer' && row.original.bank_account?.name ? ` - ${row.original.bank_account.name}` : ''}
                        </span>
                    );
                },
            },
            {
                accessorKey: 'status',
                header: 'Status',
                cell: ({ getValue }) => {
                    const status = String(getValue() ?? '');
                    return <span className={`rounded px-2 py-1 text-xs font-medium ${statusClass[status] ?? ''}`}>{status}</span>;
                },
            },
            {
                accessorKey: 'keterangan',
                header: 'Keterangan',
                cell: ({ getValue }) => (getValue() as string) || '-',
            },
            {
                id: 'actions',
                header: 'Aksi',
                cell: ({ row }) => {
                    const cashbon = row.original;
                    if (cashbon.status !== 'Diajukan') return <span className="text-muted-foreground">-</span>;

                    const updateStatus = (status: 'Disetujui' | 'Ditolak', keterangan?: string) => {
                        router.patch(
                            `/cashbon/${cashbon.id}/status`,
                            { status, keterangan },
                            { preserveScroll: true },
                        );
                    };

                    return (
                        <div className="flex gap-2">
                            <Button
                                size="sm"
                                title={`Setujui (${cashbon.source ?? 'Cash'})`}
                                onClick={() => updateStatus('Disetujui')}
                            >
                                Setujui
                            </Button>
                            <Button
                                size="sm"
                                variant="destructive"
                                onClick={() => {
                                    const reason = window.prompt('Alasan penolakan (opsional):');
                                    if (reason === null) return;
                                    updateStatus('Ditolak', reason || undefined);
                                }}
                            >
                                Tolak
                            </Button>
                        </div>
                    );
                },
            },
        ],
        [],
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kasbon" />
            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">Kasbon Karyawan</h1>
                    <p className="text-sm text-muted-foreground">
                        Setujui atau tolak pengajuan kasbon karyawan. Saat disetujui, sistem mengikuti pilihan pegawai: Cash mengurangi
                        cash drawer, Transfer dicatat sebagai Cash Out Debit.
                    </p>
                </div>
                <div className="rounded-xl border p-4">
                    <DataTable columns={columns} data={cashbons} enableSearching filterColumn={['kode', 'tanggal', 'source', 'status']} />
                </div>
            </div>
        </AppLayout>
    );
}
