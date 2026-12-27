import { CheckboxField } from '@/components/tenancy/checkbox-field';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Input } from '@/components/ui/input';
import type { Account, Option } from '@/types';

export function AccountFields({
    account,
    types,
    errors,
}: {
    account?: Account;
    types: Option[];
    errors: Partial<Record<string, string>>;
}) {
    // En una cuenta de sistema solo se cambia el nombre.
    const system = account?.is_system ?? false;

    return (
        <>
            <div className="grid gap-6 sm:grid-cols-3">
                <Field
                    id="code"
                    label="Código"
                    hint={
                        system
                            ? 'Cuenta del sistema: el código no cambia.'
                            : 'Ej.: EXTRA. De 2 a 10 caracteres, sin espacios.'
                    }
                    error={errors.code}
                >
                    <Input
                        id="code"
                        name={system ? undefined : 'code'}
                        defaultValue={account?.code}
                        required={!system}
                        disabled={system}
                        maxLength={10}
                        className="uppercase"
                    />
                </Field>
                <div className="sm:col-span-2">
                    <Field id="name" label="Nombre" error={errors.name}>
                        <Input
                            id="name"
                            name="name"
                            defaultValue={account?.name}
                            required
                            maxLength={100}
                        />
                    </Field>
                </div>
            </div>

            <div className="grid gap-6 sm:grid-cols-3">
                <Field id="type" label="Tipo" error={errors.type}>
                    {system ? (
                        <Input
                            id="type"
                            value={account?.type_label}
                            disabled
                            readOnly
                        />
                    ) : (
                        <NativeSelect
                            id="type"
                            name="type"
                            defaultValue={account?.type ?? 'income'}
                        >
                            {types.map((type) => (
                                <option key={type.value} value={type.value}>
                                    {type.label}
                                </option>
                            ))}
                        </NativeSelect>
                    )}
                </Field>
                <Field
                    id="due_day"
                    label="Día de vencimiento"
                    hint="Los cargos vencen ese día del mes; si el mes es más corto, el último."
                    error={errors.due_day}
                >
                    <Input
                        id="due_day"
                        name="due_day"
                        type="number"
                        min={1}
                        max={31}
                        defaultValue={account?.due_day ?? 10}
                        required
                    />
                </Field>
            </div>

            {(!account || account.type === 'income') && (
                <CheckboxField
                    id="is_ordinary"
                    label="Cuenta de cuota ordinaria"
                    hint="La cuota mensual de las viviendas, como las expensas. Solo en cuentas de ingreso; las multas, las cuotas extraordinarias y los cargos individuales no cuentan."
                    defaultChecked={account?.is_ordinary ?? false}
                />
            )}

            {!system && (
                <CheckboxField
                    id="is_active"
                    label="Activa"
                    hint="Una cuenta inactiva no se ofrece para nuevas tarifas ni cargos."
                    defaultChecked={account?.is_active ?? true}
                />
            )}
        </>
    );
}
