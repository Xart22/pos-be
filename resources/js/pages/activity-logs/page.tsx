import { DataTable } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { FormEvent, useMemo, useState } from 'react';

type ActivityLogRow = {
    id: number;
    tanggal: string;
    user: string;
    action: string;
    subject: string;
    description: string | null;
    changes: Record<string, unknown> | null;
    ip_address: string | null;
};

type Props = {
    logs: ActivityLogRow[];
    filters: { action?: string; from?: string; to?: string };
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Activity Log', href: '/activity-logs' }];

const actionLabels: Record<string, string> = {
    create: 'Create',
    update: 'Update',
    delete: 'Delete',
    login: 'Login',
    logout: 'Logout',
    correct_drawer: 'Koreksi Drawer',
    close_period: 'Tutup Periode',
    reopen_period: 'Buka Kunci Periode',
};

const actionColor: Record<string, string> = {
    create: 'bg-green-100 text-green-800',
    update: 'bg-yellow-100 text-yellow-800',
    delete: 'bg-red-100 text-red-800',
    login: 'bg-blue-100 text-blue-800',
    logout: 'bg-gray-100 text-gray-800',
    correct_drawer: 'bg-orange-100 text-orange-800',
    close_period: 'bg-red-100 text-red-800',
    reopen_period: 'bg-yellow-100 text-yellow-800',
};

export default function ActivityLogsPage({ logs, filters }: Props) {
    const [action, setAction] = useState(filters.action ?? 'all');
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');

    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            '/activity-logs',
            {
                action: action === 'all' ? undefined : action,
                from: from || undefined,
                to: to || undefined,
            },
            { preserveState: true, replace: true },
        );
    };

    const columns = useMemo<ColumnDef<ActivityLogRow>[]>(
        () => [
            { accessorKey: 'tanggal', header: 'Waktu' },
            { accessorKey: 'user', header: 'User' },
            {
                accessorKey: 'action',
                header: 'Aksi',
                cell: ({ getValue }) => {
                    const value = String(getValue() ?? '');
                    return (
                        <span className={`rounded px-2 py-1 text-xs font-medium ${actionColor[value] ?? 'bg-gray-100 text-gray-800'}`}>
                            {actionLabels[value] ?? value}
                        </span>
                    );
                },
            },
            { accessorKey: 'subject', header: 'Objek' },
            { accessorKey: 'description', header: 'Deskripsi' },
            {
                accessorKey: 'changes',
                header: 'Perubahan',
                cell: ({ getValue }) => {
                    const value = getValue() as Record<string, unknown> | null;
                    if (!value) return <span>-</span>;
                    return <pre className="max-w-[420px] overflow-x-auto text-xs">{JSON.stringify(value, null, 2)}</pre>;
                },
            },
            { accessorKey: 'ip_address', header: 'IP' },
        ],
        [],
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Activity Log" />
            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">Activity Log</h1>
                    <p className="text-sm text-muted-foreground">Catatan aktivitas user: siapa melakukan apa dan kapan.</p>
                </div>

                <form onSubmit={submit} className="flex flex-wrap items-end gap-2 rounded-xl border p-4">
                    <div>
                        <label className="mb-1 block text-sm">Aksi</label>
                        <Select value={action} onValueChange={setAction}>
                            <SelectTrigger className="w-40">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Semua</SelectItem>
                                {Object.entries(actionLabels).map(([value, label]) => (
                                    <SelectItem key={value} value={value}>
                                        {label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <div>
                        <label className="mb-1 block text-sm">Dari</label>
                        <Input type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
                    </div>
                    <div>
                        <label className="mb-1 block text-sm">Sampai</label>
                        <Input type="date" value={to} onChange={(e) => setTo(e.target.value)} />
                    </div>
                    <Button type="submit">Terapkan</Button>
                    <Button
                        type="button"
                        variant="secondary"
                        onClick={() => {
                            setAction('all');
                            setFrom('');
                            setTo('');
                            router.get('/activity-logs', {}, { preserveState: true, replace: true });
                        }}
                    >
                        Reset
                    </Button>
                </form>

                <div className="rounded-xl border p-4">
                    <DataTable
                        columns={columns}
                        data={logs}
                        enableSearching
                        filterColumn={['user', 'action', 'subject', 'description']}
                    />
                </div>
            </div>
        </AppLayout>
    );
}
