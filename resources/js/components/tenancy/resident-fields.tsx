import { CheckboxField } from '@/components/tenancy/checkbox-field';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Input } from '@/components/ui/input';
import type { Option, Resident } from '@/types';

export function ResidentFields({
    resident,
    relations,
    errors,
}: {
    resident?: Resident;
    relations: Option[];
    errors: Partial<Record<string, string>>;
}) {
    return (
        <>
            <Field
                id="phone"
                label="Celular (WhatsApp)"
                hint="Opcional. 8 dígitos para Bolivia, o con el código de país. Para el recordatorio de deuda."
                error={errors.phone}
            >
                <Input
                    id="phone"
                    name="phone"
                    type="tel"
                    autoComplete="off"
                    placeholder="71234567"
                    defaultValue={resident?.phone ?? ''}
                />
            </Field>

            <Field
                id="relation"
                label="Relación con la unidad"
                error={errors.relation}
            >
                <NativeSelect
                    id="relation"
                    name="relation"
                    defaultValue={resident?.relation ?? 'owner'}
                >
                    {relations.map((relation) => (
                        <option key={relation.value} value={relation.value}>
                            {relation.label}
                        </option>
                    ))}
                </NativeSelect>
            </Field>

            <div className="grid gap-4">
                <CheckboxField
                    id="is_primary"
                    label="Residente principal"
                    hint="Uno por unidad: si marcás a otro, el anterior deja de serlo."
                    defaultChecked={resident?.is_primary}
                />
                <CheckboxField
                    id="is_billing_contact"
                    label="Contacto de cobro"
                    hint="A quien se dirigen los cobros. Uno por unidad."
                    defaultChecked={resident?.is_billing_contact}
                />
            </div>

            <div className="grid gap-6 sm:grid-cols-2">
                <Field id="since" label="Desde" error={errors.since}>
                    <Input
                        id="since"
                        name="since"
                        type="date"
                        defaultValue={resident?.since ?? ''}
                    />
                </Field>
                {resident && (
                    <Field
                        id="until"
                        label="Hasta"
                        hint="Si ya no vive o no es dueño."
                        error={errors.until}
                    >
                        <Input
                            id="until"
                            name="until"
                            type="date"
                            defaultValue={resident.until ?? ''}
                        />
                    </Field>
                )}
            </div>
        </>
    );
}
