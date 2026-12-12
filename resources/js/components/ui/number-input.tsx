import * as React from 'react';
import { Input } from './input';

function formatNum(s: string, decimal = false): string {
    if (decimal) {
        const hasComma = s.includes(',');
        const [intPart, ...rest] = s.split(',');
        const intDigits = intPart.replace(/\D/g, '');
        const frac = rest.join('').replace(/\D/g, '');
        if (!intDigits && !hasComma) return '';
        return (
            (intDigits ? Number(intDigits).toLocaleString('id-ID') : '') +
            (hasComma ? `,${frac}` : '')
        );
    }
    const raw = s.replace(/\D/g, '');
    if (!raw) return '';
    return Number(raw).toLocaleString('id-ID');
}

function parseNum(s: string, decimal = false): string {
    if (decimal) return s.replace(/\./g, '').replace(/,/g, '.');
    return s.replace(/\./g, '');
}

type Props = Omit<React.ComponentProps<'input'>, 'value' | 'onChange' | 'type'> & {
    value?: string | number;
    onValueChange?: (raw: string) => void;
    decimal?: boolean;
};

export function NumberInput({ value, onValueChange, decimal = false, ...props }: Props) {
    // Server values carry a dot decimal ("1.500"); user typing uses an id-ID comma.
    const toDisplay = (v: string | number | undefined) =>
        formatNum(String(v ?? '').replace('.', ','), decimal);

    const [display, setDisplay] = React.useState(toDisplay(value));

    React.useEffect(() => {
        setDisplay(toDisplay(value));
    }, [value, decimal]);

    return (
        <Input
            type="text"
            inputMode={decimal ? 'decimal' : 'numeric'}
            {...props}
            value={display}
            onChange={(e) => {
                const formatted = formatNum(e.target.value, decimal);
                setDisplay(formatted);
                onValueChange?.(parseNum(formatted, decimal));
            }}
        />
    );
}
