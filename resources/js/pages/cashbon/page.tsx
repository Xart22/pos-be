import { DataTable } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import formatRupiah from '@/helper/formatRupiah';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { useMemo, useState } from 'react';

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

type BankAccountOption = {
    id: number;
    name: string;
    account_number?: string | null;
};

type CashbonPageProps = {
    cashbons: CashbonRow[];
    bankAccounts: BankAccountOption[];
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Kasbon', href: '/cashbon' }];

const statusClass: Record<string, string> = {
    Diajukan: 'bg-yellow-100 text-yellow-800',
    Disetujui: 'bg-green-100 text-green-800',
    Ditolak: 'bg-red-100 text-red-800',
    Dibatalkan: 'bg-gray-100 text-gray-800',
};

export default function CashbonPage({ cashbons, bankAccounts }: CashbonPageProps) {
    const [approveTarget, setApproveTarget] = useState<CashbonRow | null>(null);
    const [selectedBankId, setSelectedBankId] = useState('');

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
                        </span>
                    );
                },
            },
            {
                id: 'bank_account',
                accessorFn: (row) => row.bank_account?.name ?? '-',
                header: 'Rekening Sumber',
                cell: ({ row, getValue }) => (row.original.source === 'Transfer' ? (getValue() as string) : '-'),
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

                    const approve = () => {
                        if ((cashbon.source ?? 'Cash') !== 'Transfer') {
                            updateStatus('Disetujui');
                            return;
                        }
                        setSelectedBankId(
                            cashbon.bank_account?.id
                                ? String(cashbon.bank_account.id)
                                : bankAccounts[0]
                                  ? String(bankAccounts[0].id)
                                  : '',
                        );
                        setApproveTarget(cashbon);
                    };

                    return (
                        <div className="flex gap-2">
                            <Button size="sm" title={`Setujui (${cashbon.source ?? 'Cash'})`} onClick={approve}>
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
        [bankAccounts],
    );

    const confirmTransferApproval = () => {
        if (!approveTarget) return;
        if (!selectedBankId) {
            window.alert('Pilih rekening sumber dana terlebih dahulu.');
            return;
        }
        router.patch(
            `/cashbon/${approveTarget.id}/status`,
            { status: 'Disetujui', bank_account_id: selectedBankId },
            {
                preserveScroll: true,
                onSuccess: () => setApproveTarget(null),
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kasbon" />
            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">Kasbon Karyawan</h1>
                    <p className="text-sm text-muted-foreground">
                        Setujui atau tolak pengajuan kasbon karyawan. Cash mengurangi cash drawer. Transfer: admin memilih rekening
                        sumber aktif, lalu dicatat sebagai Cash Out Debit dan mengurangi saldo rekening.
                    </p>
                </div>
                <div className="rounded-xl border p-4">
                    <DataTable columns={columns} data={cashbons} enableSearching filterColumn={['kode', 'tanggal', 'source', 'bank_account', 'status']} />
                </div>
            </div>

            <Dialog open={!!approveTarget} onOpenChange={(open) => !open && setApproveTarget(null)}>
                <DialogContent className="sm:max-w-[425px]">
                    <DialogHeader>
                        <DialogTitle>Setujui Kasbon Transfer</DialogTitle>
                    </DialogHeader>
                    <div className="space-y-4">
                        <p className="text-sm text-muted-foreground">
                            {approveTarget
                                ? `${approveTarget.user?.name ?? '-'} • ${formatRupiah(Number(approveTarget.jumlah ?? 0))}`
                                : ''}
                        </p>
                        <div className="space-y-2">
                            <Label>Rekening Sumber Dana</Label>
                            <Select value={selectedBankId} onValueChange={setSelectedBankId}>
                                <SelectTrigger className="w-full">
                                    <SelectValue placeholder="Pilih rekening sumber" />
                                </SelectTrigger>
                                <SelectContent>
                                    {bankAccounts.map((account) => (
                                        <SelectItem key={account.id} value={String(account.id)}>
                                            {account.name}
                                            {account.account_number ? ` (${account.account_number})` : ''}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {bankAccounts.length === 0 && (
                                <p className="text-xs text-red-500">
                                    Belum ada rekening aktif. Tambahkan di Rekening & Bank terlebih dahulu.
                                </p>
                            )}
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="secondary" onClick={() => setApproveTarget(null)}>
                                Batal
                            </Button>
                            <Button type="button" onClick={confirmTransferApproval}>
                                Setujui & Catat Debit
                            </Button>
                        </DialogFooter>
                    </div>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
