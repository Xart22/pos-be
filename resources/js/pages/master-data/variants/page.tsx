import { DataTable } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem, Variant } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { ColumnDef } from '@tanstack/react-table';
import { FormEvent, useState } from 'react';

type OptionForm = {
    id?: number | null;
    name: string;
    price: string | number;
    position: number;
};

type VariantForm = {
    name: string;
    rules_min: string | number;
    rules_max: string | number;
    options: OptionForm[];
};

type VariantsProps = {
    variants: Variant[];
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Variants', href: '/master-data/variants' }];

const emptyOption = (position: number): OptionForm => ({
    id: null,
    name: '',
    price: 0,
    position,
});

const defaultForm = (): VariantForm => ({
    name: '',
    rules_min: 0,
    rules_max: 0,
    options: [emptyOption(0), emptyOption(1)],
});

export default function VariantsPage({ variants }: VariantsProps) {
    const [editingId, setEditingId] = useState<number | null>(null);
    const { data, setData, post, put, processing, errors, reset, transform } = useForm<VariantForm>(defaultForm());

    const submit = (e: FormEvent) => {
        e.preventDefault();

        transform((form) => ({
            name: form.name,
            rules_min: Number(form.rules_min) || 0,
            rules_max: Number(form.rules_max) || 0,
            options: form.options.map((option, index) => ({
                id: option.id || undefined,
                name: option.name,
                price: Number(option.price) || 0,
                position: Number(option.position) || index,
            })),
        }));

        if (editingId) {
            put(`/master-data/variants/${editingId}`, {
                preserveScroll: true,
                onSuccess: () => {
                    setEditingId(null);
                    reset();
                },
            });
            return;
        }

        post('/master-data/variants', {
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    };

    const updateOption = (index: number, patch: Partial<OptionForm>) => {
        const options = data.options.map((option, i) => (i === index ? { ...option, ...patch } : option));
        setData('options', options);
    };

    const addOption = () => {
        setData('options', [...data.options, emptyOption(data.options.length)]);
    };

    const removeOption = (index: number) => {
        if (data.options.length <= 2) return;
        setData('options', data.options.filter((_, i) => i !== index));
    };

    const handleEdit = (variant: Variant) => {
        setEditingId(variant.id);
        setData({
            name: variant.name,
            rules_min: variant.rules_min ?? 0,
            rules_max: variant.rules_max ?? 0,
            options: (variant.options ?? []).map((option, index) => ({
                id: option.id,
                name: option.name,
                price: option.price,
                position: option.position ?? index,
            })),
        });
    };

    const cancelEdit = () => {
        setEditingId(null);
        reset();
        transform((form) => form);
    };

    const columns: ColumnDef<Variant>[] = [
        { accessorKey: 'name', header: 'Nama' },
        { accessorKey: 'rules_min', header: 'Min' },
        { accessorKey: 'rules_max', header: 'Max' },
        {
            id: 'options',
            accessorFn: (row) => (row.options ?? []).map((option) => `${option.name} (${option.price})`).join(', '),
            header: 'Opsi',
            cell: ({ getValue }) => <span className="text-sm">{getValue() as string}</span>,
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
                            if (confirm(`Hapus variant ${row.original.name}?`)) {
                                router.delete(`/master-data/variants/${row.original.id}`, { preserveScroll: true });
                            }
                        }}
                    >
                        Hapus
                    </Button>
                </div>
            ),
        },
    ];

    const errorList = Object.entries(errors);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Variants" />
            <div className="flex flex-col gap-4 p-4">
                <h1 className="text-2xl font-bold">Variants</h1>

                <form onSubmit={submit} className="space-y-4 rounded-xl border bg-white p-4 shadow-sm dark:bg-gray-900">
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                        <div>
                            <label className="mb-1 block">Nama</label>
                            <Input value={data.name} onChange={(e) => setData('name', e.target.value)} placeholder="Contoh: Size" />
                            {errors.name && <p className="text-sm text-red-500">{errors.name}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block">Rules Min</label>
                            <Input
                                type="number"
                                min="0"
                                value={data.rules_min}
                                onChange={(e) => setData('rules_min', e.target.value)}
                            />
                            {errors.rules_min && <p className="text-sm text-red-500">{errors.rules_min}</p>}
                        </div>
                        <div>
                            <label className="mb-1 block">Rules Max</label>
                            <Input
                                type="number"
                                min="0"
                                value={data.rules_max}
                                onChange={(e) => setData('rules_max', e.target.value)}
                            />
                            {errors.rules_max && <p className="text-sm text-red-500">{errors.rules_max}</p>}
                        </div>
                    </div>

                    <div>
                        <div className="mb-2 flex items-center justify-between">
                            <label className="font-medium">Opsi</label>
                            <Button type="button" variant="secondary" onClick={addOption}>
                                Tambah Opsi
                            </Button>
                        </div>
                        <div className="space-y-2">
                            {data.options.map((option, index) => (
                                <div key={index} className="grid grid-cols-1 gap-2 rounded-lg border p-3 md:grid-cols-4">
                                    <Input
                                        placeholder="Nama opsi (contoh: Large)"
                                        value={option.name}
                                        onChange={(e) => updateOption(index, { name: e.target.value })}
                                    />
                                    <CurrencyInput
                                        placeholder="Harga"
                                        value={option.price}
                                        onValueChange={(value) => updateOption(index, { price: value })}
                                    />
                                    <Input
                                        type="number"
                                        min="0"
                                        placeholder="Urutan"
                                        value={option.position}
                                        onChange={(e) => updateOption(index, { position: Number(e.target.value) || 0 })}
                                    />
                                    <Button
                                        type="button"
                                        variant="destructive"
                                        disabled={data.options.length <= 2}
                                        onClick={() => removeOption(index)}
                                    >
                                        Hapus
                                    </Button>
                                </div>
                            ))}
                        </div>
                    </div>

                    {errorList.length > 0 && (
                        <div className="rounded border border-red-300 bg-red-50 p-2 text-sm text-red-600">
                            {errorList.map(([key, message]) => (
                                <p key={key}>{String(message)}</p>
                            ))}
                        </div>
                    )}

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
                    <DataTable columns={columns} data={variants} enableSearching filterColumn={['name', 'options']} />
                </div>
            </div>
        </AppLayout>
    );
}
