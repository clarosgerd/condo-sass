import { CheckboxField } from '@/components/tenancy/checkbox-field';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Input } from '@/components/ui/input';
import { toInput } from '@/lib/rates';

type NumberOption = { value: number; label: string };
type Option = { value: string; label: string };

export type FixedExpenseTemplate = {
    id: number;
    account_id: number;
    supplier_id: number | null;
    staff_member_id: number | null;
    description: string;
    amount: number;
    method: string;
    day: number;
    is_active: boolean;
};

/** EG2 (EGR-04): los campos de un gasto fijo, para el alta y la edición. */
export function FixedExpenseFields({
    template,
    accounts,
    suppliers,
    staff,
    methods,
    errors,
}: {
    template?: FixedExpenseTemplate;
    accounts: NumberOption[];
    suppliers: NumberOption[];
    staff: NumberOption[];
    methods: Option[];
    errors: Partial<Record<string, string>>;
}) {
    return (
        <>
            <Field
                id="description"
                label="Detalle"
                hint="Como va a quedar en cada egreso: «Sueldo de portería», «Servicio de limpieza»."
                error={errors.description}
            >
                <Input
                    id="description"
                    name="description"
                    defaultValue={template?.description}
                    maxLength={255}
                    required
                />
            </Field>

            <div className="grid gap-6 sm:grid-cols-2">
                <Field id="account_id" label="Cuenta" error={errors.account_id}>
                    <NativeSelect
                        id="account_id"
                        name="account_id"
                        defaultValue={
                            template?.account_id ??
                            (accounts.length === 1 ? accounts[0].value : '')
                        }
                        required
                    >
                        <option value="">Elegí una cuenta</option>
                        {accounts.map((account) => (
                            <option key={account.value} value={account.value}>
                                {account.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="supplier_id"
                    label="Proveedor"
                    hint="Opcional."
                    error={errors.supplier_id}
                >
                    <NativeSelect
                        id="supplier_id"
                        name="supplier_id"
                        defaultValue={template?.supplier_id ?? ''}
                    >
                        <option value="">Sin proveedor</option>
                        {suppliers.map((supplier) => (
                            <option key={supplier.value} value={supplier.value}>
                                {supplier.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>

            {staff.length > 0 && (
                <Field
                    id="staff_member_id"
                    label="Sueldo de"
                    hint="Opcional: si es el sueldo mensual de una persona del personal."
                    error={errors.staff_member_id}
                >
                    <NativeSelect
                        id="staff_member_id"
                        name="staff_member_id"
                        defaultValue={template?.staff_member_id ?? ''}
                    >
                        <option value="">Nadie</option>
                        {staff.map((member) => (
                            <option key={member.value} value={member.value}>
                                {member.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            )}

            <div className="grid gap-6 sm:grid-cols-3">
                <Field
                    id="amount"
                    label="Monto"
                    hint="El de cada mes; se puede ajustar al cargarlo."
                    error={errors.amount}
                >
                    <Input
                        id="amount"
                        name="amount"
                        inputMode="decimal"
                        placeholder="0.00"
                        defaultValue={
                            template ? toInput(template.amount) : undefined
                        }
                        required
                    />
                </Field>
                <Field
                    id="day"
                    label="Día del mes"
                    hint="Si el mes es más corto, el último día."
                    error={errors.day}
                >
                    <Input
                        id="day"
                        name="day"
                        type="number"
                        min={1}
                        max={31}
                        defaultValue={template?.day ?? 1}
                        required
                    />
                </Field>
                <Field id="method" label="Forma de pago" error={errors.method}>
                    <NativeSelect
                        id="method"
                        name="method"
                        defaultValue={template?.method ?? methods[0]?.value}
                        required
                    >
                        {methods.map((method) => (
                            <option key={method.value} value={method.value}>
                                {method.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>

            <CheckboxField
                id="is_active"
                label="Activo"
                hint="Uno inactivo no se propone en la carga del mes; los egresos que ya generó quedan."
                defaultChecked={template?.is_active ?? true}
            />
        </>
    );
}
