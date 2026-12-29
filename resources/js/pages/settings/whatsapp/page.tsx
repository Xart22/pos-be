import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';

type WahaStatus = {
    status: string;
    name: string;
    connected: boolean;
    me?: { id?: string; pushName?: string } | null;
    error?: string | null;
};

type Props = {
    session: string;
    initialStatus: WahaStatus;
    notificationNumbers: {
        stock_numbers: string;
        shift_numbers: string;
        cashbon_numbers: string;
    };
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'WhatsApp', href: '/settings/whatsapp' }];

const statusLabel = (status: string) => {
    switch (status) {
        case 'WORKING':
            return 'Terhubung';
        case 'SCAN_QR_CODE':
            return 'Menunggu Scan QR';
        case 'STARTING':
            return 'Memulai...';
        case 'STOPPED':
            return 'Belum Terhubung';
        case 'FAILED':
            return 'Gagal';
        case 'UNREACHABLE':
            return 'WAHA Tidak Bisa Dihubungi';
        default:
            return status || 'Unknown';
    }
};

const statusColor = (status: string) => {
    if (status === 'WORKING') return 'bg-green-100 text-green-800';
    if (status === 'SCAN_QR_CODE' || status === 'STARTING') return 'bg-yellow-100 text-yellow-800';
    return 'bg-red-100 text-red-800';
};

export default function WhatsAppPage({ session, initialStatus, notificationNumbers }: Props) {
    const [status, setStatus] = useState<WahaStatus>(initialStatus);
    const notificationForm = useForm({
        stock_numbers: notificationNumbers.stock_numbers,
        shift_numbers: notificationNumbers.shift_numbers,
        cashbon_numbers: notificationNumbers.cashbon_numbers,
    });
    const [qrTick, setQrTick] = useState(Date.now());
    const [qrError, setQrError] = useState(false);
    const [processing, setProcessing] = useState(false);

    const refreshStatus = useCallback(async () => {
        try {
            const response = await fetch('/settings/whatsapp/status', {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (response.ok) {
                const data = (await response.json()) as WahaStatus;
                setStatus(data);
            }
        } catch {
            setStatus((prev) => ({ ...prev, status: 'UNREACHABLE', connected: false, error: 'Gagal cek status.' }));
        }
    }, []);

    useEffect(() => {
        const poll = window.setInterval(refreshStatus, 3000);
        return () => window.clearInterval(poll);
    }, [refreshStatus]);

    useEffect(() => {
        setQrError(false);
        setQrTick(Date.now());
        if (status.status !== 'SCAN_QR_CODE') return;

        const refreshQr = window.setInterval(() => {
            setQrError(false);
            setQrTick(Date.now());
        }, 15000);
        return () => window.clearInterval(refreshQr);
    }, [status.status]);

    const start = () => {
        if (processing) return;
        setProcessing(true);
        router.post(
            '/settings/whatsapp/start',
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setProcessing(false);
                    refreshStatus();
                },
            },
        );
    };

    const logout = () => {
        if (processing) return;
        if (!window.confirm('Putuskan WhatsApp dari sistem? Kamu perlu scan QR lagi untuk menghubungkan kembali.')) return;
        setProcessing(true);
        router.post(
            '/settings/whatsapp/logout',
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setProcessing(false);
                    refreshStatus();
                },
            },
        );
    };

    const saveNotificationNumbers = (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        notificationForm.post('/settings/whatsapp/notifications', { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="WhatsApp" />
            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">WhatsApp</h1>
                    <p className="text-sm text-muted-foreground">
                        Hubungkan nomor WhatsApp untuk pengiriman/notifikasi sistem langsung dari sini lewat WAHA API. Tidak perlu buka
                        dashboard WAHA.
                    </p>
                </div>

                <div className="rounded-xl border bg-card p-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p className="text-sm text-muted-foreground">Sesi WAHA</p>
                            <p className="font-mono text-lg font-semibold">{status.name || session}</p>
                        </div>
                        <span className={`rounded-full px-3 py-1 text-sm font-semibold ${statusColor(status.status)}`}>
                            {statusLabel(status.status)}
                        </span>
                    </div>

                    {status.status === 'WORKING' && (
                        <div className="mt-4 rounded-lg bg-green-50 p-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200">
                            WhatsApp terhubung
                            {status.me?.pushName ? ` sebagai ${status.me.pushName}` : ''}
                            {status.me?.id ? ` (${status.me.id})` : ''}.
                        </div>
                    )}

                    {status.error && (
                        <div className="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-200">
                            Error: {status.error}. Pastikan WAHA service berjalan dan WAHA_URL / WAHA_API_KEY benar.
                        </div>
                    )}

                    <div className="mt-4 flex flex-wrap gap-2">
                        <Button type="button" variant="secondary" onClick={refreshStatus}>
                            Refresh Status
                        </Button>
                        {status.status !== 'WORKING' && status.status !== 'UNREACHABLE' && (
                            <Button type="button" disabled={processing || status.status === 'STARTING'} onClick={start}>
                                {processing ? 'Memproses...' : 'Mulai / Tampilkan QR'}
                            </Button>
                        )}
                        {status.status !== 'STOPPED' && status.status !== 'UNREACHABLE' && (
                            <Button type="button" variant="destructive" disabled={processing} onClick={logout}>
                                Putuskan WhatsApp
                            </Button>
                        )}
                    </div>
                </div>

                <div className="rounded-xl border bg-card p-5">
                    <h2 className="text-base font-semibold">Nomor Tujuan Notifikasi WhatsApp</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Pisahkan beberapa nomor dengan koma. Format boleh <code>08...</code>, <code>628...</code>, atau{' '}
                        <code>628...@c.us</code>. Nomor karyawan untuk status kasbon diambil dari menu Users.
                    </p>
                    <form onSubmit={saveNotificationNumbers} className="mt-4 space-y-3">
                        <div className="grid gap-3 md:grid-cols-3">
                            <div>
                                <label className="mb-1 block text-sm font-medium">Notif Stok Bahan Baku</label>
                                <input
                                    type="text"
                                    className="h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                    value={notificationForm.data.stock_numbers}
                                    onChange={(e) => notificationForm.setData('stock_numbers', e.target.value)}
                                    placeholder="0822..., 0812..."
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-sm font-medium">Notif Rekap Tutup Shift</label>
                                <input
                                    type="text"
                                    className="h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                    value={notificationForm.data.shift_numbers}
                                    onChange={(e) => notificationForm.setData('shift_numbers', e.target.value)}
                                    placeholder="0822..."
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-sm font-medium">Notif Pengajuan Kasbon</label>
                                <input
                                    type="text"
                                    className="h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                    value={notificationForm.data.cashbon_numbers}
                                    onChange={(e) => notificationForm.setData('cashbon_numbers', e.target.value)}
                                    placeholder="0822..."
                                />
                            </div>
                        </div>
                        <div className="flex items-center gap-3">
                            <Button type="submit" disabled={notificationForm.processing}>
                                {notificationForm.processing ? 'Menyimpan...' : 'Simpan Nomor'}
                            </Button>
                            {notificationForm.recentlySuccessful && (
                                <span className="text-sm text-green-600">Nomor notifikasi tersimpan.</span>
                            )}
                        </div>
                    </form>
                </div>

                {status.status === 'SCAN_QR_CODE' && (
                    <div className="rounded-xl border bg-card p-5">
                        <h2 className="text-base font-semibold">Scan QR WhatsApp</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Buka WhatsApp di HP nomor toko → Perangkat Tertaut → Tautkan perangkat → scan QR di bawah. QR diperbarui
                            otomatis.
                        </p>
                        <div className="mt-4 flex flex-col items-center justify-center gap-2 rounded-lg bg-white p-4">
                            {qrError ? (
                                <p className="py-10 text-sm text-red-600">QR belum tersedia / kedaluwarsa. Tunggu refresh otomatis.</p>
                            ) : (
                                <img
                                    key={qrTick}
                                    src={`/settings/whatsapp/qr?t=${qrTick}`}
                                    alt="QR WhatsApp"
                                    className="h-64 w-64 object-contain"
                                    onError={() => setQrError(true)}
                                />
                            )}
                            <p className="text-xs text-muted-foreground">QR refresh otomatis tiap 15 detik.</p>
                        </div>
                    </div>
                )}

                {(status.status === 'STARTING' || status.status === 'STOPPED') && (
                    <div className="rounded-xl border bg-card p-5">
                        <p className="text-sm text-muted-foreground">
                            {status.status === 'STARTING'
                                ? 'WAHA sedang memulai sesi. QR akan muncul otomatis dalam beberapa detik...'
                                : 'Sesi belum berjalan. Klik "Mulai / Tampilkan QR" untuk login WhatsApp.'}
                        </p>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
