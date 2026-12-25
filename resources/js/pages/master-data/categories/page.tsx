import { DataTable } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem, Category } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { FormEvent, useState } from 'react';

type CategoriesProps = {
    categories: Category[];
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Categories', href: '/master-data/categories' }];

export default function CategoriesPage({ categories }: CategoriesProps) {
    const [editingId, setEditingId] = useState<number | null>(null);
    const { data, setData, post, put, processing, errors, reset } = useForm({
        name: '',
        icon: '',
        type: '',
        position: '0',
    });

    const typeLabel = (value?: string | null) => {
        if (value === 'kitchen') return 'Kitchen / Dapur';
        if (value === 'bar') return 'Bar / Minuman';
        return 'Belum dikelompokkan';
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const payload = {
            name: data.name,
            icon: data.icon || null,
            type: data.type || null,
            position: Number(data.position) || 0,
        };

        if (editingId) {
            put(`/master-data/categories/${editingId}`, {
                ...payload,
                preserveScroll: true,
                onSuccess: () => {
                    setEditingId(null);
                    reset();
                },
            });
            return;
        }

        post('/master-data/categories', {
            ...payload,
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    };

    const handleEdit = (category: Category) => {
        setEditingId(category.id);
        setData({
            name: category.name,
            icon: category.icon ?? '',
            type: category.type ?? '',
            position: String(category.position ?? 0),
        });
    };

    const cancelEdit = () => {
        setEditingId(null);
        reset();
    };

    const columns: ColumnDef<Category>[] = [
        { accessorKey: 'position', header: 'Urutan' },
        { accessorKey: 'name', header: 'Nama' },
        {
            accessorKey: 'icon',
            header: 'Icon',
            cell: ({ getValue }) => (getValue() as string) || '-',
        },
        {
            accessorKey: 'type',
            header: 'Kelompok Laporan',
            cell: ({ getValue }) => {
                const value = getValue() as string | null;
                const color =
                    value === 'kitchen'
                        ? 'bg-blue-100 text-blue-800'
                        : value === 'bar'
                          ? 'bg-green-100 text-green-800'
                          : 'bg-yellow-100 text-yellow-800';
                return <span className={`rounded px-2 py-1 text-xs font-medium ${color}`}>{typeLabel(value)}</span>;
            },
        },
        {
            id: 'actions',
            header: 'Aksi',
            cell: ({ row }) => (
                <div className="flex gap-2">
                    <Button size="sm" className="bg-yellow-500 text-white hover:bg-yellow-600" onClick={() => handleEdit(row.original)}>
                        Edit
                    </Button>
                    <Button
                        size="sm"
                        variant="destructive"
                        onClick={() => {
                            if (confirm(`Hapus category ${row.original.name}?`)) {
                                router.delete(`/master-data/categories/${row.original.id}`, { preserveScroll: true });
                            }
                        }}
                    >
                        Hapus
                    </Button>
                </div>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Categories" />
            <div className="flex flex-col gap-4 p-4">
                <h1 className="text-2xl font-bold">Categories</h1>

                <form onSubmit={submit} className="space-y-4 rounded-xl border bg-white p-4 shadow-sm dark:bg-gray-900">
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-4">
                        <div>
                            <label className="mb-1 block">Nama</label>
                            <Input value={data.name} onChange={(e) => setData('name', e.target.value)} placeholder="Contoh: Coffee" />
                            {errors.name && <p className="text-sm text-red-500">{errors.name}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block">Icon</label>
                            <Input value={data.icon} onChange={(e) => setData('icon', e.target.value)} placeholder="Opsional" />
                            {errors.icon && <p className="text-sm text-red-500">{errors.icon}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block">Kelompok Laporan</label>
                            <select
                                className="h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                value={data.type}
                                onChange={(e) => setData('type', e.target.value)}
                            >
                                <option value="">Belum dikelompokkan</option>
                                <option value="kitchen">Kitchen / Dapur</option>
                                <option value="bar">Bar / Minuman</option>
                            </select>
                            <p className="mt-1 text-xs text-muted-foreground">Dipakai untuk split omset Kitchen/Bar di report.</p>
                            {errors.type && <p className="text-sm text-red-500">{errors.type}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block">Urutan</label>
                            <Input
                                type="number"
                                min="0"
                                value={data.position}
                                onChange={(e) => setData('position', e.target.value)}
                            />
                            {errors.position && <p className="text-sm text-red-500">{errors.position}</p>}
                        </div>
                    </div>
                    <div className="flex justify-end gap-2">
                        {editingId && (
                            <Button type="button" variant="secondary" onClick={cancelEdit} disabled={processing}>
                                Batal
                            </Button>
                        )}
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Menyimpan...' : editingId ? 'Update' : 'Simpan'}
                        </Button>
                    </div>
                </form>

                <div className="rounded-xl border p-4">
                    <DataTable columns={columns} data={categories} enableSearching filterColumn={['name', 'icon', 'type']} />
                </div>
            </div>
        </AppLayout>
    );
}
