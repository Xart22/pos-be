// resources/js/Pages/Report/Index.tsx (misal)
import { Head, router } from '@inertiajs/react';

import { DataTable } from '@/components/data-table';
import { DataTableColumnHeader } from '@/components/data-table-column-header';
import { Button } from '@/components/ui/button';
import formatRupiah from '@/helper/formatRupiah';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem, CashOut, EmployeeReport, IngredientSummary, Operational, StockRow } from '@/types';
import { ColumnDef } from '@tanstack/react-table';
import { FormEvent, useMemo, useState } from 'react';
import { cashOutColumns, ingredientColumns, omsetColumns, rekapKaryawanColumns } from './colums';

type ReportProps = {
    operational: Operational[];
    sum_operational: string;
    cash_out: CashOut[];
    total_cashbon: number;
    total_cash_out_cash: number;
    total_cash_out_debit: number;
    total_cash_out_bar: number;
    total_cash_out_kitchen: number;
    total_cash_out_operational: number;
    total_cash_out_rnd: number;
    total_subtotal: number;
    total_discount: number;
    total_redeem_count: number;
    total_redeem_value: number;
    total_waste: number;
    total_fees: number;
    total_returns: number;
    total_return_hpp: number;
    returns: {
        tanggal: string;
        order_id: string;
        refund_method: string;
        bank_account?: string | null;
        total_refund: number;
        hpp_reversed: number;
        reason: string;
        user: string;
    }[];
    voids: {
        order_id: string;
        paid_at: string | null;
        payment_method: string;
        total_price: number;
        voided_at: string | null;
        voided_by: string;
        void_reason: string | null;
    }[];
    data_karyawan: EmployeeReport[];
    transactions_food: StockRow[];
    transactions_drink: StockRow[];
    transactions_unknown: StockRow[];
    sum_ingredients: IngredientSummary[];
    redem_ingredients: IngredientSummary[];
    period: string;
    data_omset_daily: {
        date: string;
        omset: number;
        qris: number;
        transfer: number;
        cash: number;
        return_amount: number;
        opening_balance: number;
        closing_balance: number | null;
        expected_balance: number | null;
        difference: number | null;
        total_cash: number;
        bar: number;
        kitchen: number;
        unknown: number;
        cost_operational: number;
        cost_gaji: number;
        cost_bahan: number;
        cost_waste: number;
        cost_fee: number;
    }[];
    startDate?: string;
    endDate?: string;
    canSendSalaryRecap?: boolean;
    is_snapshot?: boolean;
    snapshot_closed_at?: string | null;
    snapshot_note?: string | null;
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Report',
        href: '/report',
    },
];

const normalizeWaPhone = (phone: string) => {
    let digits = phone.replace(/\D/g, '');
    if (digits.startsWith('0')) digits = `62${digits.slice(1)}`;
    else if (digits.startsWith('8')) digits = `62${digits}`;
    return digits;
};

export default function ReportPage({
    operational,
    sum_operational,
    cash_out,
    total_cash_out_cash,
    total_cash_out_debit,
    total_cash_out_bar,
    total_cash_out_kitchen,
    total_cash_out_operational,
    total_cash_out_rnd,
    total_subtotal,
    total_discount,
    total_redeem_count,
    total_redeem_value,
    total_waste,
    total_fees,
    total_returns,
    total_return_hpp,
    returns,
    voids,
    data_karyawan,
    transactions_food,
    transactions_drink,
    transactions_unknown,
    sum_ingredients,
    redem_ingredients,
    period,
    data_omset_daily,
    startDate,
    endDate,
    canSendSalaryRecap = false,
    is_snapshot = false,
    snapshot_closed_at,
    snapshot_note,
}: ReportProps) {
    const hppOf = (rows: StockRow[]) =>
        rows.reduce((sum, record) => sum + (record.used_ingredients ?? []).reduce((s, ing) => s + (Number(ing.cost) || 0), 0), 0);

    const totalOmset = data_omset_daily.reduce((sum, record) => sum + record.omset, 0);
    const totalHpp = data_omset_daily.reduce((sum, record) => sum + Number(record.cost_bahan || 0), 0);
    const totalTransfer = data_omset_daily.reduce((sum, record) => sum + Number(record.transfer || 0), 0);
    const totalOperational = data_omset_daily.reduce((sum, record) => sum + record.cost_operational, 0);
    const totalGajiBeban = data_omset_daily.reduce((sum, record) => sum + record.cost_gaji, 0);
    const totalWasteDaily = data_omset_daily.reduce((sum, record) => sum + (record.cost_waste ?? 0), 0);
    const totalFeeDaily = data_omset_daily.reduce((sum, record) => sum + Number(record.cost_fee || 0), 0);
    const totalBiayaFee = Number(total_fees || 0) || totalFeeDaily;
    const totalLabaKotor = totalOmset - totalHpp;
    const totalLabaBersih = totalOmset - totalHpp - totalOperational - totalGajiBeban - totalWasteDaily - totalBiayaFee;
    const totalCashOutAll = cash_out.reduce((sum, record) => sum + Number(record.amount), 0);

    const cashSalesTotal = data_omset_daily.reduce((sum, record) => sum + record.cash, 0);
    const openingTotal = data_omset_daily.reduce((sum, record) => sum + Number(record.opening_balance || 0), 0);
    const expectedFormula = openingTotal + cashSalesTotal - total_cash_out_cash;
    const closedDrawerRows = data_omset_daily.filter((record) => record.closing_balance !== null && record.closing_balance !== undefined);
    const closingTotal = closedDrawerRows.reduce((sum, record) => sum + Number(record.closing_balance || 0), 0);
    const expectedStoredTotal = closedDrawerRows.reduce((sum, record) => sum + Number(record.expected_balance || 0), 0);
    const differenceStoredTotal = closedDrawerRows.reduce((sum, record) => sum + Number(record.difference || 0), 0);
    const hasUnclosedDrawer = data_omset_daily.some(
        (record) => Number(record.opening_balance || 0) > 0 && (record.closing_balance === null || record.closing_balance === undefined),
    );

    // ====== STATE FILTER TANGGAL ======
    const [start, setStart] = useState(startDate ?? '');
    const [end, setEnd] = useState(endDate ?? '');

    const employeeColumns = useMemo<ColumnDef<EmployeeReport>[]>(() => {
        if (!canSendSalaryRecap) return rekapKaryawanColumns;
        return [
            ...rekapKaryawanColumns,
            {
                id: 'wa',
                header: () => <div className="text-center">Rekap WA</div>,
                cell: ({ row }) => {
                    const employee = row.original;
                    const digits = normalizeWaPhone(employee.phone ?? '');
                    const hasPhone = digits.length >= 9;
                    if (!hasPhone) {
                        return (
                            <div className="text-center">
                                <Button type="button" size="sm" disabled title="Nomor WhatsApp belum diisi">
                                    Nomor WA Kosong
                                </Button>
                            </div>
                        );
                    }
                    const message = employee.wa_recap_message ?? '';
                    const url = `https://wa.me/${digits}?text=${encodeURIComponent(message)}`;
                    return (
                        <div className="text-center">
                            <Button asChild size="sm">
                                <a
                                    href={url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    title={`Buka WhatsApp ${employee.phone}`}
                                >
                                    Kirim Rekap WA
                                </a>
                            </Button>
                        </div>
                    );
                },
                enableSorting: false,
            },
        ];
    }, [canSendSalaryRecap]);

    const handleFilter = (e: FormEvent) => {
        e.preventDefault();

        // Bangun URL sesuai optional param: /stock-opname/{start?}/{end?}
        const segments: string[] = ['/report'];

        if (start) segments.push(start);
        if (end) segments.push(end);

        const url = segments.join('/');

        router.get(
            url,
            {},
            {
                preserveScroll: true,
                preserveState: true,
            },
        );
    };
    const handleReset = () => {
        setStart(startDate ?? '');
        setEnd(endDate ?? '');
        router.get('/report', {}, { preserveScroll: true });
    };
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Report" />

            <div className="space-y-6 px-4 py-6 md:px-8">
                {/* HEADER PERIODE */}
                <div className="flex flex-col gap-2">
                    <h1 className="text-2xl font-bold">Report Keuangan</h1>
                    <p className="text-sm text-muted-foreground">
                        Periode hari operasional:{' '}
                        <span className="font-semibold">
                            {startDate} s/d {endDate}
                        </span>
                    </p>
                    {is_snapshot && (
                        <div className="rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-900 dark:border-blue-800 dark:bg-blue-950 dark:text-blue-100">
                            <b>Snapshot periode tertutup</b> — laporan ini diambil saat tutup buku
                            {snapshot_closed_at ? ` ${snapshot_closed_at}` : ''}. Perubahan master (gaji, operational, harga, kategori)
                            setelah tutup buku tidak mengubah laporan ini. Koreksi setelah tutup buku harus dicatat di periode berjalan
                            atau buka kunci periode.
                            {snapshot_note ? <div className="mt-1 text-xs">Catatan tutup buku: {snapshot_note}</div> : null}
                        </div>
                    )}
                </div>
                <form
                    onSubmit={handleFilter}
                    className="flex flex-col gap-3 rounded-xl border bg-white p-4 shadow-sm md:flex-row md:items-end dark:bg-gray-900"
                >
                    <div className="flex flex-1 flex-col gap-1">
                        <label className="text-sm font-medium">Tanggal Mulai</label>
                        <input
                            type="date"
                            className="h-9 rounded-md border px-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:bg-gray-900"
                            value={start}
                            onChange={(e) => setStart(e.target.value)}
                        />
                    </div>

                    <div className="flex flex-1 flex-col gap-1">
                        <label className="text-sm font-medium">Tanggal Selesai</label>
                        <input
                            type="date"
                            className="h-9 rounded-md border px-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:bg-gray-900"
                            value={end}
                            onChange={(e) => setEnd(e.target.value)}
                        />
                    </div>

                    <div className="flex gap-2">
                        <Button type="submit" className="mt-1 md:mt-0">
                            Terapkan
                        </Button>
                        <Button type="button" variant="secondary" className="mt-1 md:mt-0" onClick={handleReset}>
                            Reset
                        </Button>
                    </div>
                </form>
                {/* SUMMARY UTAMA */}
                <div className="grid grid-cols-1 gap-4 md:grid-cols-4 xl:grid-cols-8">
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">Total Omset (Terbayar)</p>
                        <p className="text-lg font-semibold">{formatRupiah(totalOmset)}</p>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">Total Semua Cash Out</p>
                        <p className="text-lg font-semibold">{formatRupiah(totalCashOutAll)}</p>
                        <p className="text-[11px] text-muted-foreground">Termasuk Debit &amp; non-stok</p>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">Cash Out Tunai</p>
                        <p className="text-lg font-semibold">{formatRupiah(total_cash_out_cash)}</p>
                        <p className="text-[11px] text-muted-foreground">Source Cash saja</p>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">Total HPP (Cost Bahan)</p>
                        <p className="text-lg font-semibold">{formatRupiah(totalHpp)}</p>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">Biaya Waste</p>
                        <p className="text-lg font-semibold">{formatRupiah(total_waste)}</p>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">Fee MDR / Settlement</p>
                        <p className="text-lg font-semibold">{formatRupiah(totalBiayaFee)}</p>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">Total Laba Kotor</p>
                        <p className="text-lg font-semibold">{formatRupiah(totalLabaKotor)}</p>
                        <p className="text-[11px] text-muted-foreground">Omset - HPP</p>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">Laba Bersih (Akrual)</p>
                        <p className={totalLabaBersih < 0 ? 'text-lg font-semibold text-red-500' : 'text-lg font-semibold'}>
                            {formatRupiah(totalLabaBersih)}
                        </p>
                        <p className="text-[11px] text-muted-foreground">Omset - HPP - Operasional - Gaji - Waste - Fee MDR</p>
                    </div>
                </div>
                <div className="rounded-xl border bg-muted/30 p-4 text-xs text-muted-foreground">
                    <p className="font-medium text-foreground">Cara baca angka:</p>
                    <ul className="mt-1 list-disc space-y-1 pl-5">
                        <li>
                            <b>Laba bersih (akrual)</b> = Omset - HPP - Operasional prorata - Beban gaji (absensi) - Waste - Fee
                            MDR/Settlement. Pembelian stok tidak langsung dibebankan; HPP keluar saat bahan terjual/waste. Kasbon bukan beban
                            tambahan. QRIS/Transfer baru masuk saldo rekening setelah di-settle; fee diakui saat settlement. Omset & HPP
                            sudah dikurangi retur sebagian (retur restock mengembalikan HPP; non-restock HPP tetap).
                        </li>
                        <li>
                            <b>Cash Out non-stok Operasional/Lainnya</b> hanya mengurangi kas dan tidak dikurangi lagi dari laba (dianggap realisasi
                            beban operasional bulanan / bukan beban tambahan).
                        </li>
                        <li>
                            <b>Uang fisik drawer</b> = Saldo Awal + Penjualan Cash - Cash Out Tunai. Kasbon tunai dicatat sebagai Cash Out
                            (description netral) sehingga tidak tampil sebagai pos kasbon terpisah. QRIS/Transfer/Debit dan Cash In tidak masuk
                            drawer.
                        </li>
                        <li>
                            Hari operasional mulai 05:00 WIB; transaksi 00:00-04:59 masuk hari operasional sebelumnya. Void mengubah laporan periode
                            transaksi asal; refund tunai dicatat sebagai Cash Out di periode void.
                        </li>
                    </ul>
                </div>
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <div className="rounded-xl border bg-card p-4">
                        <h2 className="mb-2 text-base font-semibold">Ringkasan Mutasi Kas (Cash)</h2>
                        <div className="space-y-1 text-sm">
                            <p>Penjualan Cash: {formatRupiah(cashSalesTotal)}</p>
                            <p>Cash Out Tunai: {formatRupiah(total_cash_out_cash)}</p>
                            <p
                                className={
                                    cashSalesTotal - total_cash_out_cash < 0
                                        ? 'font-semibold text-red-500'
                                        : 'font-semibold text-green-600'
                                }
                            >
                                Arus Kas Bersih (Mutasi): {formatRupiah(cashSalesTotal - total_cash_out_cash)}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Tidak termasuk saldo awal. QRIS, Transfer, Debit, dan Cash In tidak dihitung sebagai kas drawer.
                            </p>
                        </div>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <h2 className="mb-2 text-base font-semibold">Rekonsiliasi Kas Drawer</h2>
                        <div className="space-y-1 text-sm">
                            <p>Saldo Awal (Opening): {formatRupiah(openingTotal)}</p>
                            <p>+ Penjualan Cash: {formatRupiah(cashSalesTotal)}</p>
                            <p>- Cash Out Tunai: {formatRupiah(total_cash_out_cash)}</p>
                            <p className="font-semibold">Expected (Rumus): {formatRupiah(expectedFormula)}</p>
                            <p>Closing Aktual (Drawer Tertutup): {closedDrawerRows.length > 0 ? formatRupiah(closingTotal) : '-'}</p>
                            <p className={differenceStoredTotal < 0 ? 'font-semibold text-red-500' : 'font-semibold text-green-600'}>
                                Selisih Tersimpan: {closedDrawerRows.length > 0 ? formatRupiah(differenceStoredTotal) : '-'}
                            </p>
                            {closedDrawerRows.length > 0 && Math.abs(expectedStoredTotal - expectedFormula) > 1 && (
                                <p className="text-xs text-yellow-600">
                                    Expected tersimpan drawer tertutup: {formatRupiah(expectedStoredTotal)} (beda karena tanggal/sesi cash
                                    out).
                                </p>
                            )}
                            {hasUnclosedDrawer && (
                                <p className="text-xs text-yellow-600">
                                    Ada drawer yang belum ditutup; Closing &amp; Selisih hanya menghitung drawer yang sudah ditutup.
                                </p>
                            )}
                        </div>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <h2 className="mb-2 text-base font-semibold">Diskon &amp; Redeem</h2>
                        <div className="space-y-1 text-sm">
                            <p>Total Subtotal (termasuk redeem): {formatRupiah(total_subtotal)}</p>
                            <p>Total Diskon/Promo: {formatRupiah(total_discount)}</p>
                            <p>Jumlah Transaksi Redeem: {total_redeem_count}</p>
                            <p>Nilai Redeem: {formatRupiah(total_redeem_value)}</p>
                            <p className="text-xs text-muted-foreground">
                                Redeem tidak menambah omset, tetapi biaya bahan non-excluded tetap masuk HPP.
                            </p>
                        </div>
                    </div>
                </div>
                {/* SECTION: LAPORAN OMSET HARIAN & Cash Out */}
                <div className="rounded-xl border bg-card">
                    <div className="flex items-center justify-between px-4 pt-4 md:px-6 md:pt-6">
                        <div>
                            <h2 className="text-lg font-semibold">Laporan Omset Harian</h2>
                            <p className="text-xs text-muted-foreground">
                                Rekap omset harian per hari operasional (berdasarkan waktu pembayaran/paid_at). Kolom Kitchen/Bar mengikuti Kelompok
                                Laporan pada master Categories; kategori yang belum dikelompokkan masuk ke kolom Unknown.
                            </p>
                        </div>
                    </div>

                    <div className="px-2 pt-2 pb-4 md:px-6 md:pb-6">
                        <DataTable columns={omsetColumns} data={data_omset_daily} enableSearching={true} />
                        {/* Total Omset */}
                        <div className="mt-4 flex flex-row justify-end gap-6">
                            <span className="text-sm font-semibold">Total Omset: {formatRupiah(totalOmset)}</span>
                            <span className="text-sm font-semibold">
                                Total QRIS: {formatRupiah(data_omset_daily.reduce((sum, record) => sum + record.qris, 0))}
                            </span>
                            <span className="text-sm font-semibold">Total Transfer: {formatRupiah(totalTransfer)}</span>
                            <span className="text-sm font-semibold">Total Cash: {formatRupiah(cashSalesTotal)}</span>
                            <span className="text-sm font-semibold">HPP / Cost Bahan: {formatRupiah(totalHpp)}</span>
                            <span className="text-sm font-semibold">Laba Kotor: {formatRupiah(totalLabaKotor)}</span>
                            <span className="text-sm font-semibold">Operasional: {formatRupiah(totalOperational)}</span>
                            <span className="text-sm font-semibold">Beban Gaji: {formatRupiah(totalGajiBeban)}</span>
                            <span className="text-sm font-semibold">Waste: {formatRupiah(totalWasteDaily)}</span>
                            <span className="text-sm font-semibold">Fee MDR/Settlement: {formatRupiah(totalBiayaFee)}</span>
                            <span className="text-sm font-semibold">Retur: {formatRupiah(total_returns)}</span>
                            <span className="text-sm font-semibold">HPP Dibalikkan: {formatRupiah(total_return_hpp)}</span>
                            <span className="text-sm font-semibold">Laba Bersih (Akrual): {formatRupiah(totalLabaBersih)}</span>
                        </div>
                    </div>
                </div>
                {returns.length > 0 && (
                    <div className="rounded-xl border bg-card">
                        <div className="px-4 pt-4 md:px-6 md:pt-6">
                            <h2 className="text-lg font-semibold">Retur / Refund Sebagian (Periode Retur)</h2>
                            <p className="text-xs text-muted-foreground">
                                Retur mengurangi omset dan HPP (untuk item restock) di periode retur. Refund tunai tercatat sebagai Cash
                                Out Cash; refund transfer mengurangi rekening bank.
                            </p>
                        </div>
                        <div className="px-2 pt-2 pb-4 md:px-6 md:pb-6">
                            <DataTable
                                columns={[
                                    { accessorKey: 'tanggal', header: 'Tanggal' },
                                    { accessorKey: 'order_id', header: 'Order ID' },
                                    {
                                        id: 'refund',
                                        accessorFn: (row) =>
                                            row.refund_method + (row.bank_account ? ` - ${row.bank_account}` : ''),
                                        header: 'Refund',
                                    },
                                    {
                                        accessorKey: 'total_refund',
                                        header: 'Total Refund',
                                        cell: ({ getValue }) => formatRupiah(Number(getValue() || 0)),
                                    },
                                    {
                                        accessorKey: 'hpp_reversed',
                                        header: 'HPP Dibalikkan',
                                        cell: ({ getValue }) => formatRupiah(Number(getValue() || 0)),
                                    },
                                    { accessorKey: 'reason', header: 'Alasan' },
                                    { accessorKey: 'user', header: 'Admin' },
                                ]}
                                data={returns}
                                enableSearching
                            />
                        </div>
                    </div>
                )}
                {voids.length > 0 && (
                    <div className="rounded-xl border bg-card">
                        <div className="px-4 pt-4 md:px-6 md:pt-6">
                            <h2 className="text-lg font-semibold">Penyesuaian Void / Refund (Periode Void)</h2>
                            <p className="text-xs text-muted-foreground">
                                Void mengubah laporan periode transaksi asal; daftar ini mencatat kapan void dilakukan, oleh siapa, dan
                                alasannya. Refund tunai lintas sesi tercatat sebagai Cash Out di periode void.
                            </p>
                        </div>
                        <div className="px-2 pt-2 pb-4 md:px-6 md:pb-6">
                            <DataTable
                                columns={[
                                    { accessorKey: 'voided_at', header: 'Waktu Void' },
                                    { accessorKey: 'order_id', header: 'Order ID' },
                                    { accessorKey: 'paid_at', header: 'Tgl Bayar Asal' },
                                    { accessorKey: 'payment_method', header: 'Metode' },
                                    {
                                        accessorKey: 'total_price',
                                        header: 'Total',
                                        cell: ({ getValue }) => formatRupiah(Number(getValue() || 0)),
                                    },
                                    { accessorKey: 'void_reason', header: 'Alasan' },
                                    { accessorKey: 'voided_by', header: 'Di-void Oleh' },
                                ]}
                                data={voids}
                                enableSearching
                            />
                        </div>
                    </div>
                )}
                <div className="rounded-xl border bg-card">
                    <div className="flex items-center justify-between px-4 pt-4 md:px-6 md:pt-6">
                        <div>
                            <h2 className="text-lg font-semibold">Rekap Penjualan</h2>
                            <p className="text-xs text-muted-foreground">
                                Rekap penjualan menu berdasarkan Kelompok Laporan kategori: Minuman/Bar dan Makanan/Kitchen.
                            </p>
                        </div>
                    </div>
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div className="px-2 pt-2 pb-4 md:px-6 md:pb-6">
                            <span className="mb-2 block font-semibold">Minuman / Bar</span>
                            <DataTable
                                columns={[
                                    {
                                        id: 'menu_name',
                                        accessorFn: (row) => row.menu ?? row.name ?? '',
                                        header: ({ column }) => <DataTableColumnHeader column={column} title="Menu" />,
                                        cell: ({ getValue }) => <span className="font-medium">{getValue() as string}</span>,
                                        enableSorting: true,
                                    },
                                    {
                                        accessorKey: 'quantity',
                                        header: ({ column }) => <DataTableColumnHeader column={column} title="Quantity" />,
                                        enableSorting: true,
                                    },
                                    {
                                        accessorKey: 'base_price',
                                        header: ({ column }) => <DataTableColumnHeader column={column} title="Base Price" />,
                                        cell: ({ getValue }) => formatRupiah(getValue<number>()),
                                        enableSorting: true,
                                    },
                                    {
                                        accessorKey: 'variant_price',
                                        header: ({ column }) => <DataTableColumnHeader column={column} title="Variant Price" />,
                                        cell: ({ getValue }) => formatRupiah(getValue<number>()),
                                        enableSorting: true,
                                    },
                                    {
                                        accessorKey: 'total_price',
                                        header: ({ column }) => <DataTableColumnHeader column={column} title="Total Price" />,
                                        cell: ({ getValue }) => formatRupiah(getValue<number>()),
                                        enableSorting: true,
                                    },
                                ]}
                                data={transactions_drink}
                                enableSearching
                            />
                            <div className="mt-4 flex flex-row justify-end gap-6">
                                <span className="text-sm font-semibold">
                                    Total Penjualan:
                                    {formatRupiah(transactions_drink.reduce((sum, record) => sum + record.total_price, 0))}
                                </span>
                                <span className="text-sm font-semibold">
                                    Total HPP:
                                    {formatRupiah(hppOf(transactions_drink))}
                                </span>
                                <span className="text-sm font-semibold">
                                    Laba Kotor:
                                    {formatRupiah(
                                        transactions_drink.reduce((sum, record) => sum + record.total_price, 0) - hppOf(transactions_drink),
                                    )}
                                </span>
                            </div>
                        </div>
                        <div className="px-2 pt-2 pb-4 md:px-6 md:pb-6">
                            <span className="mb-2 block font-semibold">Makanan / Kitchen</span>
                            <DataTable
                                columns={[
                                    {
                                        id: 'menu_name',
                                        accessorFn: (row) => row.menu ?? row.name ?? '',
                                        header: ({ column }) => <DataTableColumnHeader column={column} title="Menu" />,
                                        cell: ({ getValue }) => <span className="font-medium">{getValue() as string}</span>,
                                        enableSorting: true,
                                    },
                                    {
                                        accessorKey: 'quantity',
                                        header: ({ column }) => <DataTableColumnHeader column={column} title="Quantity" />,
                                        enableSorting: true,
                                    },
                                    {
                                        accessorKey: 'base_price',
                                        header: ({ column }) => <DataTableColumnHeader column={column} title="Base Price" />,
                                        cell: ({ getValue }) => formatRupiah(getValue<number>()),
                                        enableSorting: true,
                                    },
                                    {
                                        accessorKey: 'variant_price',
                                        header: ({ column }) => <DataTableColumnHeader column={column} title="Variant Price" />,
                                        cell: ({ getValue }) => formatRupiah(getValue<number>()),
                                        enableSorting: true,
                                    },
                                    {
                                        accessorKey: 'total_price',
                                        header: ({ column }) => <DataTableColumnHeader column={column} title="Total Price" />,
                                        cell: ({ getValue }) => formatRupiah(getValue<number>()),
                                        enableSorting: true,
                                    },
                                ]}
                                data={transactions_food}
                                enableSearching
                            />
                            <div className="mt-4 flex flex-row justify-end gap-6">
                                <span className="text-sm font-semibold">
                                    Total Penjualan:
                                    {formatRupiah(transactions_food.reduce((sum, record) => sum + record.total_price, 0))}
                                </span>
                                <span className="text-sm font-semibold">
                                    Total HPP:
                                    {formatRupiah(hppOf(transactions_food))}
                                </span>
                                <span className="text-sm font-semibold">
                                    Laba Kotor:
                                    {formatRupiah(transactions_food.reduce((sum, record) => sum + record.total_price, 0) - hppOf(transactions_food))}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                {transactions_unknown.length > 0 && (
                    <div className="rounded-xl border bg-card">
                        <div className="px-4 pt-4 md:px-6 md:pt-6">
                            <h2 className="text-lg font-semibold">Transaksi Kategori Belum Dikelompokkan (Unknown)</h2>
                            <p className="text-xs text-muted-foreground">
                                Kategori belum punya Kelompok Laporan (Kitchen/Bar). Setel di Master Data &gt; Categories agar masuk split
                                Kitchen/Bar.
                            </p>
                        </div>
                        <div className="px-2 pt-2 pb-4 md:px-6 md:pb-6">
                            <DataTable
                                columns={[
                                    {
                                        id: 'menu_name',
                                        accessorFn: (row) => row.menu ?? row.name ?? '',
                                        header: ({ column }) => <DataTableColumnHeader column={column} title="Menu" />,
                                        cell: ({ getValue }) => <span className="font-medium">{getValue() as string}</span>,
                                    },
                                    { accessorKey: 'quantity', header: 'Quantity' },
                                    {
                                        accessorKey: 'base_price',
                                        header: 'Base Price',
                                        cell: ({ getValue }) => formatRupiah(getValue<number>()),
                                    },
                                    {
                                        accessorKey: 'variant_price',
                                        header: 'Variant Price',
                                        cell: ({ getValue }) => formatRupiah(getValue<number>()),
                                    },
                                    {
                                        accessorKey: 'total_price',
                                        header: 'Total Price',
                                        cell: ({ getValue }) => formatRupiah(getValue<number>()),
                                    },
                                ]}
                                data={transactions_unknown}
                                enableSearching
                            />
                        </div>
                    </div>
                )}
                <div className="rounded-xl border bg-card">
                    <div className="flex items-center justify-between px-4 pt-4 md:px-6 md:pt-6">
                        <div>
                            <h2 className="text-lg font-semibold">Rekap Gaji Karyawan</h2>
                            <p className="text-xs text-muted-foreground">
                                Laba bersih memakai Beban Gaji (bruto absensi). Kolom Gaji Take Home adalah setelah potongan kasbon dan tidak dipakai
                                ulang sebagai beban. Isi nomor WhatsApp di menu Users. Tombol <b>Kirim Rekap WA</b> membuka
                                wa.me dengan pesan rekap siap kirim (tidak mengirim otomatis).
                            </p>
                        </div>
                    </div>

                    <div className="px-2 pt-2 pb-4 md:px-6 md:pb-6">
                        <DataTable columns={employeeColumns} data={data_karyawan} enableSearching={true} />

                        <div className="mt-4 flex justify-end">
                            <span className="text-sm font-semibold">
                                Total Gaji Take Home (Setelah Kasbon):{' '}
                                {formatRupiah(data_karyawan.reduce((sum, record) => sum + record.gaji_bersih, 0))}
                            </span>
                        </div>
                    </div>
                </div>
                {/* SECTION: PEMAKAIAN BAHAN BAKU */}
                <div className="rounded-xl border bg-card">
                    <div className="flex items-center justify-between px-4 pt-4 md:px-6 md:pt-6">
                        <div>
                            <h2 className="text-lg font-semibold">Pemakaian Bahan Baku</h2>
                            <p className="text-xs text-muted-foreground">
                                Rekap total penggunaan bahan baku berdasarkan penjualan selama periode ini.
                            </p>
                        </div>
                    </div>
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div className="px-2 pt-2 pb-4 md:px-6 md:pb-6">
                            <span className="mb-2 block font-semibold">Total Penjualan Bahan Baku</span>
                            <DataTable columns={ingredientColumns} data={sum_ingredients} enableSearching={true} />

                            <div className="mt-4 flex justify-end">
                                <span className="text-sm font-semibold">
                                    Total Cost: {formatRupiah(sum_ingredients.reduce((sum, item) => sum + (Number(item.cost) || 0), 0))}
                                </span>
                            </div>
                        </div>
                        <div className="px-2 pt-2 pb-4 md:px-6 md:pb-6">
                            <span className="mb-2 block font-semibold">Total Redem Bahan Baku</span>
                            <DataTable columns={ingredientColumns} data={redem_ingredients} enableSearching={true} />
                            <div className="mt-4 flex justify-end">
                                <span className="text-sm font-semibold">
                                    Total Cost: {formatRupiah(redem_ingredients.reduce((sum, item) => sum + (Number(item.cost) || 0), 0))}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                <div className="rounded-xl border bg-card">
                    <div className="flex items-center justify-between px-4 pt-4 md:px-6 md:pt-6">
                        <div>
                            <h2 className="text-lg font-semibold">Laporan Cash Out</h2>
                            <p className="text-xs text-muted-foreground">
                                Rekap pengeluaran kas (pembelian bahan + non-stok) selama periode ini. Hanya Source Cash yang mengurangi kas drawer.
                            </p>
                        </div>
                    </div>

                    <div className="px-2 pt-2 pb-4 md:px-6 md:pb-6">
                        <DataTable columns={cashOutColumns} data={cash_out} enableSearching={true} />
                        <div className="mt-4 flex flex-row justify-end gap-6">
                            <span className="text-sm font-semibold">Total Cash Out Tunai (Cash): {formatRupiah(total_cash_out_cash)}</span>
                            <span className="text-sm font-semibold">Total Cash Out Debit: {formatRupiah(total_cash_out_debit)}</span>
                        </div>
                        <div className="mt-4 flex flex-row justify-end gap-6">
                            <span className="text-sm font-semibold">Total Belanja Bar: {formatRupiah(total_cash_out_bar)}</span>
                            <span className="text-sm font-semibold">Total Belanja Kitchen: {formatRupiah(total_cash_out_kitchen)}</span>
                            <span className="text-sm font-semibold">Total Operasional: {formatRupiah(total_cash_out_operational)}</span>
                            <span className="text-sm font-semibold">Total RND: {formatRupiah(total_cash_out_rnd)}</span>
                            <span className="text-sm font-semibold">Total Semua Cash Out: {formatRupiah(totalCashOutAll)}</span>
                        </div>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
