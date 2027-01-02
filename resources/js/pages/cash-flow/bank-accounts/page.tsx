import { DataTable } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
import { Input } from '@/components/ui/input';
import formatRupiah from '@/helper/formatRupiah';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { FormEvent, useMemo, useState } from 'react';

type BankAccount = {
    id: number;
    name: string;
    type: string;
    account_number?: string | null;
    opening_balance: number | string;
    current_balance: number | string;
    balance_start_date?: string | null;
    is_active: boolean;
};

type Mutation = {
    id: number;
    tanggal: string;
    bank_account: string;
    type: 'credit' | 'debit';
    amount: number;
    description: string | null;
    reference: string;
};

type Props = {
    accounts: BankAccount[];
    mutations: Mutation[];
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Rekening & Bank', href: '/cash-flow/bank-accounts' }];

export default function BankAccountsPage({ accounts, mutations }: Props) {
    const accountForm = useForm({ name: '', type: 'bank', account_number: '', opening_balance: '' });
    const mutationForm = useForm({ bank_account_id: '', tanggal: '', type: 'credit', amount: '', description: '' });
    const [showAccountForm, setShowAccountForm] = useState(accounts.length === 0);

    const submitAccount = (e: FormEvent) => {
        e.preventDefault();
        accountForm.post('/cash-flow/bank-accounts', {
            preserveScroll: true,
            onSuccess: () => accountForm.reset(),
        });
    };

    const resetBalance = (account: BankAccount) => {
        if (
            !window.confirm(
                `Reset saldo ${account.name} menjadi hanya transaksi bulan ini? Riwayat mutasi lama tetap tersimpan di database, tapi tidak dihitung di saldo dan disembunyikan dari daftar mutasi rekening ini.`,
            )
        ) {
            return;
        }
        router.post(`/cash-flow/bank-accounts/${account.id}/reset-balance`, {}, { preserveScroll: true });
    };

    const submitMutation = (e: FormEvent) => {
        e.preventDefault();
        if (!mutationForm.data.bank_account_id) {
            window.alert('Pilih rekening dulu.');
            return;
        }
        mutationForm.post(`/cash-flow/bank-accounts/${mutationForm.data.bank_account_id}/mutations`, {
            preserveScroll: true,
            onSuccess: () => mutationForm.reset('amount', 'description', 'tanggal'),
        });
    };

    const columns = useMemo<ColumnDef<Mutation>[]>(
        () => [
            { accessorKey: 'tanggal', header: 'Tanggal' },
            { accessorKey: 'bank_account', header: 'Rekening' },
            {
                accessorKey: 'type',
                header: 'Tipe',
                cell: ({ getValue }) => {
                    const type = String(getValue());
                    return (
                        <span className={`rounded px-2 py-1 text-xs font-medium ${type === 'credit' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'}`}>
                            {type === 'credit' ? 'Masuk' : 'Keluar'}
                        </span>
                    );
                },
            },
            {
                accessorKey: 'amount',
                header: 'Nominal',
                cell: ({ row }) => (
                    <span className={row.original.type === 'credit' ? 'text-green-700' : 'text-red-600'}>
                        {row.original.type === 'credit' ? '+' : '-'}
                        {formatRupiah(row.original.amount)}
                    </span>
                ),
            },
            { accessorKey: 'description', header: 'Deskripsi' },
            { accessorKey: 'reference', header: 'Referensi' },
        ],
        [],
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Rekening & Bank" />
            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">Rekening & Bank</h1>
                    <p className="text-sm text-muted-foreground">
                        Saldo rekening bank/QRIS/e-wallet. Settlement QRIS/Transfer menambah saldo (net setelah fee), Cash Out Debit
                        mengurangi saldo rekening. Mutasi manual untuk koreksi/rekonsiliasi rekening.
                    </p>
                </div>

                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                    {accounts.map((account) => (
                        <div key={account.id} className="rounded-xl border bg-card p-4">
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <p className="text-base font-semibold">{account.name}</p>
                                    <p className="text-xs uppercase text-muted-foreground">
                                        {account.type} {account.account_number ? `• ${account.account_number}` : ''}
                                    </p>
                                </div>
                                <span className={`rounded px-2 py-1 text-xs font-medium ${account.is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600'}`}>
                                    {account.is_active ? 'Aktif' : 'Nonaktif'}
                                </span>
                            </div>
                            <p className="mt-3 text-2xl font-bold">{formatRupiah(Number(account.current_balance || 0))}</p>
                            <p className="mt-1 text-xs text-muted-foreground">Saldo awal: {formatRupiah(Number(account.opening_balance || 0))}</p>
                            {account.balance_start_date && (
                                <p className="mt-1 text-xs text-blue-600">Saldo dihitung sejak {account.balance_start_date}</p>
                            )}
                            <div className="mt-3">
                                <Button type="button" size="sm" variant="outline" onClick={() => resetBalance(account)}>
                                    Reset Saldo Bulan Ini
                                </Button>
                            </div>
                        </div>
                    ))}
                </div>

                <div className="rounded-xl border bg-card p-4">
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="text-base font-semibold">Tambah Rekening</h2>
                        <Button type="button" variant="secondary" onClick={() => setShowAccountForm((v) => !v)}>
                            {showAccountForm ? 'Tutup' : 'Tambah Rekening'}
                        </Button>
                    </div>
                    {showAccountForm && (
                        <form onSubmit={submitAccount} className="grid gap-3 md:grid-cols-4">
                            <div>
                                <label className="mb-1 block text-sm">Nama Rekening</label>
                                <Input value={accountForm.data.name} onChange={(e) => accountForm.setData('name', e.target.value)} placeholder="BCA / QRIS Toko" />
                                {accountForm.errors.name && <p className="text-sm text-red-500">{accountForm.errors.name}</p>}
                            </div>
                            <div>
                                <label className="mb-1 block text-sm">Tipe</label>
                                <select
                                    className="h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                    value={accountForm.data.type}
                                    onChange={(e) => accountForm.setData('type', e.target.value)}
                                >
                                    <option value="bank">Bank</option>
                                    <option value="qris">QRIS</option>
                                    <option value="ewallet">E-Wallet</option>
                                </select>
                            </div>
                            <div>
                                <label className="mb-1 block text-sm">No. Rekening (opsional)</label>
                                <Input value={accountForm.data.account_number} onChange={(e) => accountForm.setData('account_number', e.target.value)} placeholder="123xxxx" />
                            </div>
                            <div>
                                <label className="mb-1 block text-sm">Saldo Awal</label>
                                <CurrencyInput
                                    value={accountForm.data.opening_balance}
                                    onValueChange={(value) => accountForm.setData('opening_balance', String(value))}
                                    placeholder="0"
                                />
                                {accountForm.errors.opening_balance && <p className="text-sm text-red-500">{accountForm.errors.opening_balance}</p>}
                            </div>
                            <div className="md:col-span-4 flex justify-end">
                                <Button type="submit" disabled={accountForm.processing}>
                                    Simpan Rekening
                                </Button>
                            </div>
                        </form>
                    )}
                </div>

                <div className="rounded-xl border bg-card p-4">
                    <h2 className="mb-3 text-base font-semibold">Mutasi Manual / Rekonsiliasi</h2>
                    <form onSubmit={submitMutation} className="grid gap-3 md:grid-cols-5">
                        <div>
                            <label className="mb-1 block text-sm">Rekening</label>
                            <select
                                className="h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                value={mutationForm.data.bank_account_id}
                                onChange={(e) => mutationForm.setData('bank_account_id', e.target.value)}
                            >
                                <option value="">Pilih rekening</option>
                                {accounts.map((account) => (
                                    <option key={account.id} value={account.id}>
                                        {account.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div>
                            <label className="mb-1 block text-sm">Tanggal</label>
                            <Input type="date" value={mutationForm.data.tanggal} onChange={(e) => mutationForm.setData('tanggal', e.target.value)} />
                        </div>
                        <div>
                            <label className="mb-1 block text-sm">Tipe</label>
                            <select
                                className="h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                value={mutationForm.data.type}
                                onChange={(e) => mutationForm.setData('type', e.target.value)}
                            >
                                <option value="credit">Masuk (Credit)</option>
                                <option value="debit">Keluar (Debit)</option>
                            </select>
                        </div>
                        <div>
                            <label className="mb-1 block text-sm">Nominal</label>
                            <CurrencyInput
                                value={mutationForm.data.amount}
                                onValueChange={(value) => mutationForm.setData('amount', String(value))}
                                placeholder="0"
                            />
                            {mutationForm.errors.amount && <p className="text-sm text-red-500">{mutationForm.errors.amount}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block text-sm">Deskripsi</label>
                            <Input value={mutationForm.data.description} onChange={(e) => mutationForm.setData('description', e.target.value)} placeholder="Bunga bank / koreksi" />
                            {mutationForm.errors.description && <p className="text-sm text-red-500">{mutationForm.errors.description}</p>}
                        </div>
                        <div className="md:col-span-5 flex justify-end">
                            <Button type="submit" disabled={mutationForm.processing}>
                                Simpan Mutasi
                            </Button>
                        </div>
                    </form>
                </div>

                <div className="rounded-xl border p-4">
                    <h2 className="mb-1 text-base font-semibold">Mutasi Terakhir</h2>
                    {accounts.some((account) => account.balance_start_date) && (
                        <p className="mb-3 text-xs text-muted-foreground">
                            Mutasi lama tetap tampil sebagai riwayat. Saldo dihitung dari penjualan non-tunai bulan berjalan dikurangi
                            pengeluaran rekening bulan berjalan; settlement lintas bulan tidak dihitung penuh.
                        </p>
                    )}
                    <DataTable columns={columns} data={mutations} enableSearching filterColumn={['bank_account', 'type', 'description', 'reference']} />
                </div>
            </div>
        </AppLayout>
    );
}
