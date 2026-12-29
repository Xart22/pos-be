import { DataTable } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
import { Card } from '@/components/ui/card';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { convertToRupiah } from '@/lib/utils';
import { Absensi, type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { columns } from './columns';

type CashbonHistoryRow = {
    id: number;
    kode: string;
    tanggal: string;
    jumlah: number | string;
    source?: string | null;
    status: string;
    keterangan?: string | null;
};

type PayrollPaymentRow = {
    id: number;
    period: string;
    total_gaji: number;
    total_cashbon: number;
    take_home: number;
    paid_at?: string | null;
    note?: string | null;
};

type DashboardProps = {
    absensis: Absensi[];
    fullTimeCount: number;
    totalEarnings: number;
    paid: number;
    type: string;
    cashbonHistory?: CashbonHistoryRow[];
    payrollPeriod?: string | null;
    payrollPayment?: PayrollPaymentRow | null;
    payrollHistory?: PayrollPaymentRow[];
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
];

export default function Dashboard({
    absensis,
    fullTimeCount,
    totalEarnings,
    paid,
    type,
    cashbonHistory = [],
    payrollPeriod,
    payrollPayment,
    payrollHistory = [],
}: DashboardProps) {
    // check the time today
    const today = new Date();
    const currentHour = today.getHours();
    const disabledPagi = currentHour >= 12;
    const disabledSiang = currentHour < 12 || currentHour >= 18;
    const [location, setLocation] = useState<{
        latitude: number | null;
        longitude: number | null;
    }>({
        latitude: null,
        longitude: null,
    });
    const [selectedShift, setSelectedShift] = useState<string | undefined>(undefined);

    const handleShiftChange = (value: string) => {
        setSelectedShift(value);
    };
    const [error, setError] = useState('');

    const [amount, setAmount] = useState<string>('');
    const [cashbonSource, setCashbonSource] = useState<'Cash' | 'Transfer'>('Cash');

    const [dialogRequestCashbonOpen, setDialogRequestCashbonOpen] = useState(false);
    const [dialogOpen, setDialogOpen] = useState(false);

    const handleSumitRequestCashbon = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();

        const formData = new FormData();
        formData.append('amount', amount);
        formData.append('source', cashbonSource);

        router.post('/cashbon/request', formData, {
            onSuccess: () => {
                //close the dialog
                setAmount('');
                setCashbonSource('Cash');
                setDialogRequestCashbonOpen(false);
            },
            onError: (error) => {
                console.error('Error submitting cashout request:', error);
            },
        });
    };

    const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (!location.latitude || !location.longitude) {
            console.error('Location not available');
            return;
        }
        if (!selectedShift) {
            console.error('Shift not selected');
            return;
        }

        const formData = new FormData();
        formData.append('latitude', navigator.geolocation ? location.latitude.toString() : '');
        formData.append('longitude', navigator.geolocation ? location.longitude.toString() : '');
        formData.append('shift', selectedShift);
        formData.append('type', type);
        router.post('/dashboard/absensi', formData, {
            onSuccess: () => {},
            onError: (error) => {
                console.error('Error submitting absensi:', error);
                setError(error.location || 'An error occurred while submitting absensi.');
            },
        });
    };

    useEffect(() => {
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(
                (position) => {
                    setLocation({
                        latitude: position.coords.latitude,
                        longitude: position.coords.longitude,
                    });
                },
                (err) => {
                    setError(err.message);
                    console.error('Error getting location:', err);
                },
            );
        } else {
            setError('Geolocation is not supported by this browser.');
        }
    }, []);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-col gap-6 p-4 md:p-6 lg:p-8">
                {/* Cards Section */}
                <div className="grid auto-rows-[1fr] grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {/* Card 1: Total Absensi */}
                    <div className="rounded-xl border border-border dark:border-gray-700">
                        <Card className="flex h-full flex-col items-center justify-center p-6 text-center">
                            <h2 className="text-base font-semibold text-muted-foreground">Total Absensi</h2>
                            <div className="mt-2 flex items-center justify-center gap-6">
                                <div>
                                    <p className="text-3xl font-bold text-primary">{absensis.length} Hari</p>
                                    <p className="text-xs text-muted-foreground">Hadir</p>
                                </div>
                                <div>
                                    <p className="text-3xl font-bold text-primary">{fullTimeCount} Kali</p>
                                    <p className="text-xs text-muted-foreground">Full Time</p>
                                </div>
                            </div>
                        </Card>
                    </div>

                    {/* Card 2: Absen Masuk / Button */}
                    <div className="rounded-xl border border-border dark:border-gray-700">
                        <Card className="flex h-full flex-col items-center justify-center p-6 text-center">
                            {type === 'Absen Masuk' ? (
                                <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                                    <DialogTrigger asChild>
                                        <Button size="lg" className="w-full max-w-xs">
                                            {type}
                                        </Button>
                                    </DialogTrigger>
                                    <DialogContent className="mt-3 sm:max-w-[425px]">
                                        <DialogHeader>
                                            <DialogTitle>{type}</DialogTitle>
                                        </DialogHeader>
                                        <form onSubmit={handleSubmit} className="space-y-4">
                                            {location ? (
                                                <div className="text-sm text-muted-foreground">
                                                    <p>Latitude: {location.latitude}</p>
                                                    <p>Longitude: {location.longitude}</p>
                                                </div>
                                            ) : error ? (
                                                <p className="text-sm text-red-500">Error: {error}</p>
                                            ) : (
                                                <p className="text-sm text-muted-foreground">Loading location...</p>
                                            )}

                                            <div>
                                                <Label htmlFor="shift">Shift</Label>
                                                <Select onValueChange={handleShiftChange} value={selectedShift}>
                                                    <SelectTrigger className="mt-1 w-full">
                                                        <SelectValue placeholder="Pilih shift" />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem value="Pagi" disabled={disabledPagi}>
                                                            Pagi
                                                        </SelectItem>
                                                        <SelectItem value="Siang" disabled={disabledSiang}>
                                                            Siang
                                                        </SelectItem>
                                                        <SelectItem value="Full Time" disabled={disabledPagi}>
                                                            Full Time
                                                        </SelectItem>
                                                    </SelectContent>
                                                </Select>
                                            </div>

                                            <DialogFooter>
                                                <Button type="submit" className="w-full bg-green-600 hover:bg-green-700">
                                                    Submit
                                                </Button>
                                            </DialogFooter>

                                            {error && <p className="mt-2 text-sm text-red-500">Error: {error}</p>}
                                        </form>
                                    </DialogContent>
                                </Dialog>
                            ) : (
                                <>
                                    <p className="text-2xl font-bold text-muted-foreground">{type}</p>
                                    <Button className="mt-4 w-full max-w-xs bg-green-600 hover:bg-green-700" disabled>
                                        {type}
                                    </Button>
                                </>
                            )}
                        </Card>
                    </div>

                    {/* Card 3: Earnings Summary */}
                    <div className="rounded-xl border border-border dark:border-gray-700">
                        <Card className="flex h-full flex-col items-center justify-center p-6 text-center">
                            <div className="flex h-full flex-row items-center justify-between gap-6">
                                <div>
                                    <h2 className="text-sm font-semibold text-muted-foreground">Estimasi Gaji Bersih</h2>
                                    <p className="text-base font-bold text-red-600">{convertToRupiah((totalEarnings - paid).toString(), 'Rp ')}</p>
                                </div>
                                <div>
                                    <h2 className="text-sm font-semibold text-muted-foreground">Kasbon Disetujui</h2>
                                    <p className="text-base font-bold text-green-600">{convertToRupiah(paid.toString(), 'Rp ')}</p>
                                </div>
                                <div>
                                    <h2 className="text-sm font-semibold text-muted-foreground">Total Earnings</h2>
                                    <p className="text-base font-bold text-blue-600">{convertToRupiah(totalEarnings.toString(), 'Rp ')}</p>
                                </div>
                            </div>
                            <div className="mt-4 w-full max-w-md rounded-lg border border-border p-3 text-sm dark:border-gray-700">
                                <p className="font-medium">
                                    Status Gaji {payrollPeriod ?? ''}:{' '}
                                    <span
                                        className={`rounded px-2 py-0.5 text-xs font-medium ${
                                            payrollPayment ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800'
                                        }`}
                                    >
                                        {payrollPayment ? 'Sudah Dibayar' : 'Belum Dibayar'}
                                    </span>
                                </p>
                                {payrollPayment && (
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        Take home {convertToRupiah(Number(payrollPayment.take_home ?? 0).toString(), 'Rp ')} •{' '}
                                        {payrollPayment.paid_at}
                                    </p>
                                )}
                            </div>
                            <Dialog open={dialogRequestCashbonOpen} onOpenChange={setDialogRequestCashbonOpen}>
                                <DialogTrigger asChild>
                                    <Button size="lg" className="w-full max-w-xs">
                                        Ajukan Kasbon
                                    </Button>
                                </DialogTrigger>
                                <DialogContent className="mt-3 sm:max-w-[425px]">
                                    <DialogHeader>
                                        <DialogTitle>Ajukan Kasbon</DialogTitle>
                                    </DialogHeader>
                                    <form onSubmit={handleSumitRequestCashbon} className="space-y-4">
                                        <Label htmlFor="amount">Amount</Label>
                                        <CurrencyInput
                                            name="amount"
                                            id="amount"
                                            placeholder="Contoh: 50000"
                                            className="mt-1 w-full"
                                            required
                                            value={amount}
                                            onValueChange={(value) => setAmount(String(value))}
                                        />

                                        <div className="space-y-2">
                                            <Label>Diterima Sebagai</Label>
                                            <Select
                                                value={cashbonSource}
                                                onValueChange={(value) => setCashbonSource(value as 'Cash' | 'Transfer')}
                                            >
                                                <SelectTrigger className="w-full">
                                                    <SelectValue placeholder="Pilih cara penerimaan" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="Cash">Cash / Tunai</SelectItem>
                                                    <SelectItem value="Transfer">Transfer</SelectItem>
                                                </SelectContent>
                                            </Select>
                                            <p className="text-xs text-muted-foreground">
                                                Pilih Cash kalau uang diambil tunai dari drawer, Transfer kalau dikirim ke rekening. Rekening sumber dana dipilih admin saat menyetujui.
                                            </p>
                                        </div>

                                        <DialogFooter>
                                            <Button type="submit" className="w-full bg-green-600 hover:bg-green-700">
                                                Submit
                                            </Button>
                                        </DialogFooter>
                                    </form>
                                </DialogContent>
                            </Dialog>
                        </Card>
                    </div>
                </div>

                {/* Table Section */}
                <div className="relative w-full overflow-hidden rounded-xl border border-border dark:border-gray-700">
                    <div className="px-4 py-8 md:px-8">
                        <DataTable columns={columns} data={absensis} filterColumn={['kode', 'name', 'harga', 'stock', 'satuan', 'deskripsi']} />
                    </div>
                </div>

                {/* Riwayat Pengajuan Kasbon */}
                <div className="relative w-full overflow-hidden rounded-xl border border-border dark:border-gray-700">
                    <div className="px-4 py-4 md:px-8">
                        <h2 className="text-base font-semibold">Riwayat Pengajuan Kasbon</h2>
                        <p className="text-xs text-muted-foreground">Semua pengajuan kasbon Anda beserta status approval admin.</p>
                    </div>
                    <div className="overflow-x-auto px-4 pb-6 md:px-8">
                        {cashbonHistory.length === 0 ? (
                            <p className="py-4 text-sm text-muted-foreground">Belum ada pengajuan kasbon.</p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="bg-muted text-left">
                                    <tr>
                                        <th className="px-3 py-2">Tanggal</th>
                                        <th className="px-3 py-2">Kode</th>
                                        <th className="px-3 py-2 text-right">Jumlah</th>
                                        <th className="px-3 py-2">Diterima</th>
                                        <th className="px-3 py-2">Status</th>
                                        <th className="px-3 py-2">Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {cashbonHistory.map((cashbon) => {
                                        const statusClass =
                                            cashbon.status === 'Disetujui'
                                                ? 'bg-green-100 text-green-800'
                                                : cashbon.status === 'Ditolak'
                                                  ? 'bg-red-100 text-red-800'
                                                  : 'bg-yellow-100 text-yellow-800';
                                        return (
                                            <tr key={cashbon.id} className="border-t">
                                                <td className="px-3 py-2">{cashbon.tanggal}</td>
                                                <td className="px-3 py-2 text-xs">{cashbon.kode}</td>
                                                <td className="px-3 py-2 text-right font-medium">
                                                    {convertToRupiah(Number(cashbon.jumlah ?? 0).toString(), 'Rp ')}
                                                </td>
                                                <td className="px-3 py-2">{cashbon.source || 'Cash'}</td>
                                                <td className="px-3 py-2">
                                                    <span className={`rounded px-2 py-1 text-xs font-medium ${statusClass}`}>{cashbon.status}</span>
                                                </td>
                                                <td className="px-3 py-2">{cashbon.keterangan || '-'}</td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        )}
                    </div>
                </div>

                {/* Riwayat Pembayaran Gaji */}
                <div className="relative w-full overflow-hidden rounded-xl border border-border dark:border-gray-700">
                    <div className="px-4 py-4 md:px-8">
                        <h2 className="text-base font-semibold">Riwayat Pembayaran Gaji</h2>
                        <p className="text-xs text-muted-foreground">Gaji yang sudah ditandai dibayar oleh admin/owner.</p>
                    </div>
                    <div className="overflow-x-auto px-4 pb-6 md:px-8">
                        {payrollHistory.length === 0 ? (
                            <p className="py-4 text-sm text-muted-foreground">Belum ada pembayaran gaji.</p>
                        ) : (
                            <table className="w-full text-sm">
                                <thead className="bg-muted text-left">
                                    <tr>
                                        <th className="px-3 py-2">Periode</th>
                                        <th className="px-3 py-2 text-right">Total Gaji</th>
                                        <th className="px-3 py-2 text-right">Kasbon</th>
                                        <th className="px-3 py-2 text-right">Take Home</th>
                                        <th className="px-3 py-2">Dibayar</th>
                                        <th className="px-3 py-2">Catatan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {payrollHistory.map((payroll) => (
                                        <tr key={payroll.id} className="border-t">
                                            <td className="px-3 py-2">{payroll.period}</td>
                                            <td className="px-3 py-2 text-right">
                                                {convertToRupiah(Number(payroll.total_gaji ?? 0).toString(), 'Rp ')}
                                            </td>
                                            <td className="px-3 py-2 text-right">
                                                {convertToRupiah(Number(payroll.total_cashbon ?? 0).toString(), 'Rp ')}
                                            </td>
                                            <td className="px-3 py-2 text-right font-semibold">
                                                {convertToRupiah(Number(payroll.take_home ?? 0).toString(), 'Rp ')}
                                            </td>
                                            <td className="px-3 py-2">{payroll.paid_at || '-'}</td>
                                            <td className="px-3 py-2">{payroll.note || '-'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
