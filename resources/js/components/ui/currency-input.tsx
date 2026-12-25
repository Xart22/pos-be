import * as React from 'react';

import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type CurrencyInputProps = Omit<React.ComponentProps<typeof Input>, 'value' | 'onChange' | 'type'> & {
    value?: string | number | null;
    onValueChange: (value: number) => void;
    prefix?: string;
};

export function CurrencyInput({ value, onValueChange, className, prefix = 'Rp', ...props }: CurrencyInputProps) {
    const numeric = value === null || value === undefined || value === '' ? 0 : Number(value);
    const display =
        value === null || value === undefined || value === '' || Number.isNaN(numeric) || numeric === 0
            ? ''
            : new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(numeric);

    return (
        <div className="relative">
            {prefix && (
                <span className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-muted-foreground">{prefix}</span>
            )}
            <Input
                {...props}
                type="text"
                inputMode="numeric"
                value={display}
                onChange={(e) => {
                    const digits = e.target.value.replace(/\D/g, '');
                    onValueChange(digits === '' ? 0 : parseInt(digits, 10));
                }}
                className={cn(prefix ? 'pl-9' : '', className)}
            />
        </div>
    );
}
