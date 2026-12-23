import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney } from '@/lib/format';
import type { FundOption } from '@/lib/funds';

/**
 * FO1 (FON-03): «Pagado con un fondo», opcional. Sin fondos no se muestra. El servidor rechaza el
 * egreso si el fondo no alcanza.
 */
export function FundField({
    funds,
    value,
    onChange,
    error,
}: {
    funds: FundOption[];
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    const { tenant } = useTenant();

    if (funds.length === 0) {
        return null;
    }

    return (
        <Field
            id="fund_id"
            label="Pagado con un fondo"
            hint="Si no, sale del saldo libre."
            error={error}
        >
            <NativeSelect
                id="fund_id"
                value={value}
                onChange={(event) => onChange(event.target.value)}
            >
                <option value="">Ninguno (saldo libre)</option>
                {funds.map((fund) => (
                    <option key={fund.id} value={fund.id}>
                        {fund.name} · tiene{' '}
                        {formatMoney(fund.balance, tenant?.currency)}
                    </option>
                ))}
            </NativeSelect>
        </Field>
    );
}
