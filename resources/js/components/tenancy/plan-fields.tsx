import { CheckboxField } from '@/components/tenancy/checkbox-field';
import { Field } from '@/components/tenancy/field';
import { Input } from '@/components/ui/input';
import type { Plan } from '@/types';

export function PlanFields({
    plan,
    errors,
}: {
    plan?: Plan;
    errors: Partial<Record<string, string>>;
}) {
    return (
        <>
            <Field id="name" label="Nombre" error={errors.name}>
                <Input
                    id="name"
                    name="name"
                    defaultValue={plan?.name}
                    required
                    maxLength={60}
                />
            </Field>

            <div className="grid gap-6 sm:grid-cols-2">
                <Field
                    id="max_units"
                    label="Tope de viviendas"
                    error={errors.max_units}
                >
                    <Input
                        id="max_units"
                        name="max_units"
                        type="number"
                        min={1}
                        defaultValue={plan?.max_units ?? ''}
                        placeholder="Sin tope"
                    />
                </Field>

                <Field
                    id="monthly_price"
                    label="Precio mensual (Bs.)"
                    error={errors.monthly_price}
                >
                    <Input
                        id="monthly_price"
                        name="monthly_price"
                        inputMode="decimal"
                        defaultValue={plan?.monthly_price_input ?? ''}
                        placeholder="Por definir"
                    />
                </Field>
            </div>

            <Field
                id="usage_rate"
                label="Cobro por uso (%)"
                hint="Porcentaje de la cuota ordinaria que cada condominio emite en el mes, por ejemplo 3. Se le cobra a la administradora a mes vencido. 0 es sin cobro por uso."
                error={errors.usage_rate}
            >
                <Input
                    id="usage_rate"
                    name="usage_rate"
                    inputMode="decimal"
                    defaultValue={plan?.usage_rate_input ?? '3'}
                    className="sm:w-40"
                />
            </Field>

            <p className="text-sm text-muted-foreground">
                El tope cuenta las viviendas activas de tipo vivienda o
                comercial; las áreas comunes no suman. Superarlo no bloquea
                nada: se avisa en el panel y a la administradora.
            </p>

            <CheckboxField
                id="is_active"
                label="Disponible para asignar"
                hint="Si lo desactivás, las administradoras que ya lo tienen lo conservan."
                defaultChecked={plan?.is_active ?? true}
            />
        </>
    );
}
