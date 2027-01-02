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
    is_active: boolean;
};

type CashflowAccount = {
    id: number;
    name: string;
    opening_balance: number;
    credit: number;
    debit: number;
    ending_balance: number;
    current_balance: number;
};

type SettlementBreakdown = {
    id: number;
    tanggal: string;
    bank_account: string;
    gross_amount: number;
    fee_amount: number;
    net_amount: number;
    previous_sales_amount: number;
    current_sales_amount: number;
    other_amount: number;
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
    month: string;
    cashflow: {
        accounts: CashflowAccount[];
        totals: {
            opening_balance: number;
            credit: number;
            debit: number;
            ending_balance: number;
        };
        non_cash_sales: number;
        settlements: SettlementBreakdown[];
    };
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Rekening & Bank', href: '/cash-flow/bank-accounts' }];

export default function BankAccountsPage({ accounts, mutations, month, cashflow }: Props) {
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
                <div className="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold">Rekening & Bank</h1>
                        <p className="text-sm text-muted-foreground">
                            Saldo aktual rekening + cashflow bulanan. Saldo rekening tidak di-reset; laporan bulanan dihitung dari saldo
                            awal bulan + penerimaan - pengeluaran.
                        </p>
                    </div>
                    <div>
                        <label className="mb-1 block text-xs text-muted-foreground">Bulan Cashflow</label>
                        <Input
                            type="month"
                            value={month}
                            onChange={(e) => {
                                if (e.target.value) {
                                    router.get('/cash-flow/bank-accounts', { month: e.target.value }, { preserveScroll: true, preserveState: true });
                                }
                            }}
                            className="w-[170px]"
                        />
                    </div>
                </div>

                <div className="rounded-xl border bg-card p-4">
                    <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 className="text-base font-semibold">Cashflow Bulanan {month}</h2>
                            <p className="text-xs text-muted-foreground">
                                Saldo aktual rekening: {formatRupiah(Number(cashflow.accounts.reduce((sum, a) => sum + a.current_balance, 0)))}
                            </p>
                        </div>
                    </div>
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        <div className="rounded-lg border bg-muted/30 p-3">
                            <p className="text-xs text-muted-foreground">Saldo Awal Bulan</p>
                            <p className="text-base font-semibold">{formatRupiah(cashflow.totals.opening_balance)}</p>
                        </div>
                        <div className="rounded-lg border bg-muted/30 p-3">
                            <p className="text-xs text-muted-foreground">Penerimaan (Credit)</p>
                            <p className="text-base font-semibold text-green-700">{formatRupiah(cashflow.totals.credit)}</p>
                        </div>
                        <div className="rounded-lg border bg-muted/30 p-3">
                            <p className="text-xs text-muted-foreground">Pengeluaran (Debit)</p>
                            <p className="text-base font-semibold text-red-600">{formatRupiah(cashflow.totals.debit)}</p>
                        </div>
                        <div className="rounded-lg border bg-muted/30 p-3">
                            <p className="text-xs text-muted-foreground">Saldo Akhir Bulan</p>
                            <p className="text-base font-bold">{formatRupiah(cashflow.totals.ending_balance)}</p>
                        </div>
                        <div className="rounded-lg border bg-muted/30 p-3">
                            <p className="text-xs text-muted-foreground">Penjualan Non-Tunai (tgl transaksi)</p>
                            <p className="text-base font-semibold">{formatRupiah(cashflow.non_cash_sales)}</p>
                        </div>
                    </div>

                    <div className="mt-4 overflow-x-auto rounded-lg border">
                        <table className="w-full min-w-[720px] text-sm">
                            <thead className="bg-muted text-left">
                                <tr>
                                    <th className="px-3 py-2">Rekening</th>
                                    <th className="px-3 py-2 text-right">Saldo Awal</th>
                                    <th className="px-3 py-2 text-right">Masuk</th>
                                    <th className="px-3 py-2 text-right">Keluar</th>
                                    <th className="px-3 py-2 text-right">Saldo Akhir</th>
                                    <th className="px-3 py-2 text-right">Saldo Aktual Sekarang</th>
                                </tr>
                            </thead>
                            <tbody>
                                {cashflow.accounts.map((account) => (
                                    <tr key={account.id} className="border-t">
                                        <td className="px-3 py-2 font-medium">{account.name}</td>
                                        <td className="px-3 py-2 text-right">{formatRupiah(account.opening_balance)}</td>
                                        <td className="px-3 py-2 text-right text-green-700">{formatRupiah(account.credit)}</td>
                                        <td className="px-3 py-2 text-right text-red-600">{formatRupiah(account.debit)}</td>
                                        <td className="px-3 py-2 text-right font-semibold">{formatRupiah(account.ending_balance)}</td>
                                        <td className="px-3 py-2 text-right">{formatRupiah(account.current_balance)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {cashflow.settlements.length > 0 && (
                        <div className="mt-4">
                            <h3 className="mb-2 text-sm font-semibold">Rincian Settlement Masuk Bulan Ini</h3>
                            <div className="overflow-x-auto rounded-lg border">
                                <table className="w-full min-w-[760px] text-sm">
                                    <thead className="bg-muted text-left">
                                        <tr>
                                            <th className="px-3 py-2">Tanggal</th>
                                            <th className="px-3 py-2">Rekening</th>
                                            <th className="px-3 py-2 text-right">Net Masuk</th>
                                            <th className="px-3 py-2 text-right">Dari Penjualan Bulan Sebelumnya</th>
                                            <th className="px-3 py-2 text-right">Dari Penjualan Bulan Ini</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {cashflow.settlements.map((settlement) => (
                                            <tr key={settlement.id} className="border-t">
                                                <td className="px-3 py-2">{settlement.tanggal}</td>
                                                <td className="px-3 py-2">{settlement.bank_account}</td>
                                                <td className="px-3 py-2 text-right font-medium">{formatRupiah(settlement.net_amount)}</td>
                                                <td className="px-3 py-2 text-right text-amber-700">
                                                    {formatRupiah(settlement.previous_sales_amount)}
                                                </td>
                                                <td className="px-3 py-2 text-right text-green-700">
                                                    {formatRupiah(settlement.current_sales_amount)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}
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
                    <h2 className="mb-3 text-base font-semibold">Mutasi Rekening Bulan {month}</h2>
                    <DataTable columns={columns} data={mutations} enableSearching filterColumn={['bank_account', 'type', 'description', 'reference']} />
                </div>
            </div>
        </AppLayout>
    );
}
