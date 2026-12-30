import { CheckboxField } from '@/components/tenancy/checkbox-field';
import { Field } from '@/components/tenancy/field';
import { Input } from '@/components/ui/input';
import type { Plan } from '@/types';

/** SP1: las funciones que puede traer un plan (`Plan::FEATURES`). */
const PLAN_FEATURES: Record<string, string> = {
    utilities: 'Servicios: lecturas de luz, agua y gas',
};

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

            {plan?.is_demo && (
                <p className="rounded-md border border-dashed p-3 text-sm text-muted-foreground">
                    Plan de la administradora Demo: no se cobra, no tiene QR de
                    pago y trae todas las funciones para mostrarlas.
                </p>
            )}

            <div className="grid gap-6 sm:grid-cols-2">
                <Field
                    id="min_units"
                    label="Desde (viviendas)"
                    hint="Solo informa: por ejemplo 151 para «más de 150»."
                    error={errors.min_units}
                >
                    <Input
                        id="min_units"
                        name="min_units"
                        type="number"
                        min={1}
                        defaultValue={plan?.min_units ?? ''}
                    />
                </Field>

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
                    label="Suscripción mensual (Bs.)"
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

                <Field
                    id="unit_price"
                    label="Precio por vivienda (Bs. al mes)"
                    hint="Se multiplica por las viviendas facturables de cada condominio."
                    error={errors.unit_price}
                >
                    <Input
                        id="unit_price"
                        name="unit_price"
                        inputMode="decimal"
                        defaultValue={plan?.unit_price_input ?? ''}
                        placeholder="Sin cobro por vivienda"
                    />
                </Field>
            </div>

            <Field
                id="usage_rate"
                label="Cobro por uso (%)"
                hint="De 1 a 3, por ejemplo 3 o 2,5, sobre lo que recauda cada condominio. Se le cobra a la administradora a mes vencido; cada administradora puede tener el suyo."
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

            <fieldset className="grid gap-2">
                <legend className="text-sm font-medium">Funciones</legend>
                {Object.entries(PLAN_FEATURES).map(([key, label]) => (
                    <label
                        key={key}
                        className="flex items-center gap-3 text-sm"
                    >
                        <input
                            type="checkbox"
                            name="features[]"
                            value={key}
                            defaultChecked={
                                plan?.is_demo || plan?.features.includes(key)
                            }
                            disabled={plan?.is_demo}
                            className="size-4 rounded border-input accent-primary"
                        />
                        {label}
                    </label>
                ))}
                {errors.features && (
                    <p className="text-sm text-destructive">
                        {errors.features}
                    </p>
                )}
            </fieldset>

            <CheckboxField
                id="is_active"
                label="Disponible para asignar"
                hint="Si lo desactivás, las administradoras que ya lo tienen lo conservan."
                defaultChecked={plan?.is_active ?? true}
            />
        </>
    );
}
