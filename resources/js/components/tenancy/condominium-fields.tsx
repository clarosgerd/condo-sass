import { Input } from '@/components/ui/input';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import type { Condominium, CondominiumOptions } from '@/types';

export function CondominiumFields({
    condominium,
    options,
    errors,
    defaultCountry = 'BO',
}: {
    condominium?: Condominium;
    options: CondominiumOptions;
    errors: Partial<Record<string, string>>;
    defaultCountry?: string;
}) {
    return (
        <>
            <Field id="name" label="Nombre" error={errors.name}>
                <Input
                    id="name"
                    name="name"
                    defaultValue={condominium?.name}
                    required
                    maxLength={120}
                />
            </Field>

            <div className="grid gap-6 sm:grid-cols-2">
                <Field
                    id="country"
                    label="País (código ISO)"
                    error={errors.country}
                >
                    <Input
                        id="country"
                        name="country"
                        defaultValue={condominium?.country ?? defaultCountry}
                        required
                        minLength={2}
                        maxLength={2}
                        className="uppercase"
                    />
                </Field>

                <Field id="currency" label="Moneda" error={errors.currency}>
                    <NativeSelect
                        id="currency"
                        name="currency"
                        defaultValue={condominium?.currency ?? 'BOB'}
                    >
                        {options.currencies.map((currency) => (
                            <option key={currency} value={currency}>
                                {currency}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>

                <Field
                    id="timezone"
                    label="Zona horaria"
                    error={errors.timezone}
                >
                    <NativeSelect
                        id="timezone"
                        name="timezone"
                        defaultValue={condominium?.timezone ?? 'America/La_Paz'}
                    >
                        {options.timezones.map((timezone) => (
                            <option key={timezone} value={timezone}>
                                {timezone}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>

                <Field
                    id="unit_label"
                    label="Cómo se llama la unidad"
                    hint="Se usa en toda la interfaz del condominio."
                    error={errors.unit_label}
                >
                    <NativeSelect
                        id="unit_label"
                        name="unit_label"
                        defaultValue={condominium?.unit_label ?? 'vivienda'}
                    >
                        {options.unit_labels.map((label) => (
                            <option key={label} value={label}>
                                {label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id="city"
                    label="Ciudad (departamento)"
                    hint="Las empresas de luz, agua y gas de esa ciudad se ofrecen primero."
                    error={errors.city}
                >
                    <NativeSelect
                        id="city"
                        name="city"
                        defaultValue={condominium?.city ?? ''}
                    >
                        <option value="">Sin elegir</option>
                        {options.departments.map((department) => (
                            <option
                                key={department.value}
                                value={department.value}
                            >
                                {department.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>

            <Field id="address" label="Dirección" error={errors.address}>
                <Input
                    id="address"
                    name="address"
                    defaultValue={condominium?.address ?? ''}
                    maxLength={255}
                />
            </Field>
        </>
    );
}
