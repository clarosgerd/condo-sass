import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import type { TreasuryForms } from '@/lib/treasuries';
import { proposeTreasury } from '@/lib/treasuries';

/**
 * CJ1 (CAJ-01): por qué caja entró o salió la plata. Sin elegir, la que corresponde a la forma de
 * pago (vacío viaja como «la propuesta» y el servidor aplica la misma regla). Con una sola caja no
 * se muestra.
 */
export function TreasuryField({
    treasuries,
    method,
    value,
    onChange,
    error,
}: {
    treasuries: TreasuryForms;
    method: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    if (treasuries.options.length < 2) {
        return null;
    }

    const proposed = String(proposeTreasury(treasuries, method));

    return (
        <Field
            id="treasury_id"
            label="Caja"
            hint={
                value === '' || value === proposed
                    ? 'La que corresponde a la forma de pago. Cambiala si fue por otra.'
                    : undefined
            }
            error={error}
        >
            <NativeSelect
                id="treasury_id"
                value={value === '' ? proposed : value}
                onChange={(event) =>
                    onChange(
                        event.target.value === proposed
                            ? ''
                            : event.target.value,
                    )
                }
            >
                {treasuries.options.map((treasury) => (
                    <option key={treasury.id} value={treasury.id}>
                        {treasury.name}
                    </option>
                ))}
            </NativeSelect>
        </Field>
    );
}
