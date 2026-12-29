import { DataTableColumnHeader } from '@/components/data-table-column-header';
import { formatQty } from '@/helper/formatQty';
import formatRupiah from '@/helper/formatRupiah';
import { CashOut, EmployeeReport, IngredientSummary } from '@/types';
import { ColumnDef } from '@tanstack/react-table';

export const ingredientColumns: ColumnDef<IngredientSummary>[] = [
    {
        accessorKey: 'name',
        id: 'name',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Bahan Baku" />,
        cell: ({ getValue }) => <span className="font-medium">{getValue() as string}</span>,
        enableSorting: true,
    },
    {
        accessorFn: (row) => Number(row.quantity) || 0,
        id: 'quantity',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Quantity" />,
        cell: ({ row, getValue }) => {
            const qty = getValue() as number;
            const unit = row.original.unit;
            return <span>{formatQty(qty, unit)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorFn: (row) => Number(row.cost ?? 0),
        id: 'cost',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Cost" />,
        cell: ({ getValue }) => {
            const cost = getValue() as number;
            if (!cost) return <span>-</span>;
            return <span>{formatRupiah(cost)}</span>;
        },
        enableSorting: true,
    },
];

export const omsetColumns: ColumnDef<{
    date: string;
    omset: number;
    qris: number;
    transfer?: number;
    cash: number;
    return_amount?: number;
    opening_balance?: number;
    closing_balance?: number | null;
    expected_balance?: number | null;
    difference?: number | null;
    cost_bahan?: number;
    cost_bahan_bar?: number;
    cost_bahan_kitchen?: number;
    cost_bahan_unknown?: number;
    cost_waste?: number;
    cost_fee?: number;
}>[] = [
    {
        accessorKey: 'date',
        id: 'date',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Tanggal" />,
        cell: ({ getValue }) => <span>{getValue() as string}</span>,
        enableSorting: true,
    },
    {
        accessorKey: 'omset',
        id: 'omset',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Omset Net (setelah retur)" />,
        cell: ({ getValue }) => {
            const omset = getValue() as number;
            return <span>{formatRupiah(omset)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'return_amount',
        id: 'return_amount',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Retur" />,
        cell: ({ getValue }) => {
            const value = Number(getValue() ?? 0);
            return <span>{formatRupiah(value)}</span>;
        },
        enableSorting: true,
    },
    {
        id: 'laba_kotor',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Laba Kotor (Omset - HPP)" />,
        cell: ({ row }) => {
            const omset = row.original.omset as number;
            const costBahan = ((row.original as any).cost_bahan as number) ?? 0;
            return <span>{formatRupiah(omset - costBahan)}</span>;
        },
        enableSorting: false,
    },
    {
        accessorKey: 'cost_bahan',
        id: 'cost_bahan',
        header: ({ column }) => <DataTableColumnHeader column={column} title="HPP / Cost Bahan" />,
        cell: ({ getValue }) => {
            const costBahan = getValue() as number;
            return <span>{formatRupiah(costBahan ?? 0)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'cost_bahan_bar',
        id: 'cost_bahan_bar',
        header: ({ column }) => <DataTableColumnHeader column={column} title="HPP Bar" />,
        cell: ({ getValue }) => <span>{formatRupiah(Number(getValue() ?? 0))}</span>,
        enableSorting: true,
    },
    {
        accessorKey: 'cost_bahan_kitchen',
        id: 'cost_bahan_kitchen',
        header: ({ column }) => <DataTableColumnHeader column={column} title="HPP Kitchen" />,
        cell: ({ getValue }) => <span>{formatRupiah(Number(getValue() ?? 0))}</span>,
        enableSorting: true,
    },
    {
        accessorKey: 'cost_bahan_unknown',
        id: 'cost_bahan_unknown',
        header: ({ column }) => <DataTableColumnHeader column={column} title="HPP Lainnya" />,
        cell: ({ getValue }) => <span>{formatRupiah(Number(getValue() ?? 0))}</span>,
        enableSorting: true,
    },
    {
        accessorKey: 'cost_gaji',
        id: 'cost_gaji',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Beban Gaji (Absensi)" />,
        cell: ({ getValue }) => {
            const gajiCost = getValue() as number;
            return <span>{formatRupiah(gajiCost)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'cost_operational',
        id: 'cost_operational',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Operasional (Prorata)" />,
        cell: ({ getValue }) => {
            const operationalCost = getValue() as number;
            return <span>{formatRupiah(operationalCost)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'cost_waste',
        id: 'cost_waste',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Biaya Waste" />,
        cell: ({ getValue }) => {
            const wasteCost = (getValue() as number) ?? 0;
            return <span>{formatRupiah(wasteCost)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'cost_fee',
        id: 'cost_fee',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Fee MDR / Settlement" />,
        cell: ({ getValue }) => {
            const feeCost = (getValue() as number) ?? 0;
            return <span>{formatRupiah(feeCost)}</span>;
        },
        enableSorting: true,
    },
    {
        id: 'laba_bersih',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Laba Bersih (Akrual)" />,
        cell: ({ row }) => {
            const omset = row.original.omset as number;
            const costBahan = ((row.original as any).cost_bahan as number) ?? 0;
            const operationalCost = ((row.original as any).cost_operational as number) ?? 0;
            const gajiCost = ((row.original as any).cost_gaji as number) ?? 0;
            const wasteCost = ((row.original as any).cost_waste as number) ?? 0;
            const feeCost = ((row.original as any).cost_fee as number) ?? 0;
            const labaBersih = omset - costBahan - operationalCost - gajiCost - wasteCost - feeCost;
            return <span className={labaBersih < 0 ? 'text-red-500' : ''}>{formatRupiah(labaBersih)}</span>;
        },
    },
    {
        accessorKey: 'bar',
        id: 'bar',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Omset Bar" />,
        cell: ({ getValue }) => {
            const bar = getValue() as number;
            return <span>{formatRupiah(bar)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'kitchen',
        id: 'kitchen',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Omset Kitchen" />,
        cell: ({ getValue }) => {
            const kitchen = getValue() as number;
            return <span>{formatRupiah(kitchen)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'qris',
        id: 'qris',
        header: ({ column }) => <DataTableColumnHeader column={column} title="QRIS" />,
        cell: ({ getValue }) => {
            const qris = getValue() as number;
            return <span>{formatRupiah(qris)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'transfer',
        id: 'transfer',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Transfer" />,
        cell: ({ getValue }) => {
            const value = (getValue() as number) ?? 0;
            return <span>{formatRupiah(value)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'cash',
        id: 'cash',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Cash / Tunai" />,
        cell: ({ getValue }) => {
            const cash = getValue() as number;
            return <span>{formatRupiah(cash)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'opening_balance',
        id: 'opening_balance',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Saldo Awal (Opening)" />,
        cell: ({ getValue }) => {
            const opening_balance = getValue() as number;
            return <span>{formatRupiah(opening_balance)}</span>;
        },
        enableSorting: true,
    },

    {
        accessorKey: 'total_cash',
        id: 'total_cash',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Cash + Saldo Awal" />,
        cell: ({ getValue }) => {
            const total_cash = getValue() as number;
            return <span>{formatRupiah(total_cash)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'closing_balance',
        id: 'closing_balance',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Saldo Akhir (Closing)" />,
        cell: ({ getValue }) => {
            const value = getValue() as number | null;
            return <span>{value === null || value === undefined ? '-' : formatRupiah(value)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'expected_balance',
        id: 'expected_balance',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Expected (Seharusnya)" />,
        cell: ({ getValue }) => {
            const value = getValue() as number | null;
            return <span>{value === null || value === undefined ? '-' : formatRupiah(value)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'difference',
        id: 'difference',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Selisih Kas" />,
        cell: ({ getValue }) => {
            const value = getValue() as number | null;
            if (value === null || value === undefined) return <span>-</span>;
            return <span className={value !== 0 ? 'text-red-500' : 'text-green-600'}>{formatRupiah(value)}</span>;
        },
        enableSorting: true,
    },
];

export const cashOutColumns: ColumnDef<CashOut>[] = [
    {
        accessorKey: 'tanggal',
        id: 'tanggal',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Tanggal" />,
        cell: ({ getValue }) => <span>{getValue() as string}</span>,
        enableSorting: true,
    },
    {
        accessorKey: 'description',
        id: 'description',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Deskripsi" />,
        //long text wrap if include \n character
        cell: ({ getValue }) => {
            const desc = getValue() as string;

            const formattedDesc = desc.replace(/\n/g, '<br />');

            return <span dangerouslySetInnerHTML={{ __html: formattedDesc }}></span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'amount',
        id: 'amount',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Jumlah" />,
        cell: ({ getValue }) => {
            const amount = getValue() as number;
            return <span>{formatRupiah(amount)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'kategori',
        id: 'kategori',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Kategori" />,
        cell: ({ getValue }) => <span>{getValue() as string}</span>,
        enableSorting: true,
    },
    {
        accessorKey: 'source',
        id: 'source',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Sumber Dana" />,
        cell: ({ getValue }) => <span>{getValue() as string}</span>,
        enableSorting: true,
    },
];

export const rekapKaryawanColumns: ColumnDef<EmployeeReport>[] = [
    {
        accessorKey: 'name',
        id: 'name',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Nama" />,
        cell: ({ getValue }) => <span>{getValue() as string}</span>,
        enableSorting: true,
    },
    {
        accessorKey: 'phone',
        id: 'phone',
        header: ({ column }) => <DataTableColumnHeader column={column} title="No. WhatsApp" />,
        cell: ({ getValue }) => <span>{(getValue() as string) || '-'}</span>,
        enableSorting: true,
    },
    {
        accessorKey: 'base_gaji',
        id: 'base_gaji',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Gaji Pokok" />,
        cell: ({ getValue }) => {
            const base_gaji = getValue() as number;
            return <span>{formatRupiah(base_gaji)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'hadir',
        id: 'hadir',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Hadir (hari)" />,
        cell: ({ getValue }) => {
            const hadir = getValue() as number;
            return <span>{hadir}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'full_time',
        id: 'full_time',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Full Shift" />,
        cell: ({ getValue }) => {
            const full_time = getValue() as number;
            return <span>{full_time}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'total_gaji',
        id: 'total_gaji',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Total Beban Gaji" />,
        cell: ({ getValue }) => {
            const total_gaji = getValue() as number;
            return <span>{formatRupiah(total_gaji)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'total_cashbon',
        id: 'total_cashbon',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Total Cashbon" />,
        cell: ({ getValue }) => {
            const total_cashbon = getValue() as number;
            return <span>{formatRupiah(total_cashbon)}</span>;
        },
        enableSorting: true,
    },
    {
        accessorKey: 'gaji_bersih',
        id: 'gaji_bersih',
        header: ({ column }) => <DataTableColumnHeader column={column} title="Gaji Take Home (Setelah Kasbon)" />,
        cell: ({ getValue }) => {
            const gaji_bersih = getValue() as number;
            return <span>{formatRupiah(gaji_bersih)}</span>;
        },
    },
];
