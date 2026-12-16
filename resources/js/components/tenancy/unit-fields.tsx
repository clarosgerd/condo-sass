import { CheckboxField } from '@/components/tenancy/checkbox-field';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Input } from '@/components/ui/input';
import type { Option, Unit } from '@/types';

export function UnitFields({
    unit,
    types,
    errors,
}: {
    unit?: Unit;
    types: Option[];
    errors: Partial<Record<string, string>>;
}) {
    const administration = unit?.is_administration ?? false;

    return (
        <>
            <div className="grid gap-6 sm:grid-cols-3">
                <Field
                    id="code"
                    label="Código"
                    hint="Ej.: A-101. Único en el condominio."
                    error={errors.code}
                >
                    <Input
                        id="code"
                        name="code"
                        defaultValue={unit?.code}
                        required
                        maxLength={30}
                        className="uppercase"
                    />
                </Field>
                <Field id="block" label="Bloque" error={errors.block}>
                    <Input
                        id="block"
                        name="block"
                        defaultValue={unit?.block ?? ''}
                        maxLength={30}
                    />
                </Field>
                <Field id="floor" label="Piso" error={errors.floor}>
                    <Input
                        id="floor"
                        name="floor"
                        defaultValue={unit?.floor ?? ''}
                        maxLength={10}
                    />
                </Field>
            </div>

            <div className="grid gap-6 sm:grid-cols-3">
                <Field id="type" label="Tipo" error={errors.type}>
                    {administration ? (
                        <Input
                            id="type"
                            value="Administración"
                            disabled
                            readOnly
                        />
                    ) : (
                        <NativeSelect
                            id="type"
                            name="type"
                            defaultValue={unit?.type ?? 'dwelling'}
                        >
                            {types.map((type) => (
                                <option key={type.value} value={type.value}>
                                    {type.label}
                                </option>
                            ))}
                        </NativeSelect>
                    )}
                </Field>
                <Field id="aliquot" label="Alícuota (%)" error={errors.aliquot}>
                    <Input
                        id="aliquot"
                        name="aliquot"
                        type="number"
                        step="0.00001"
                        min="0"
                        max="100"
                        defaultValue={unit?.aliquot ?? ''}
                    />
                </Field>
                <Field
                    id="area_m2"
                    label="Superficie (m²)"
                    error={errors.area_m2}
                >
                    <Input
                        id="area_m2"
                        name="area_m2"
                        type="number"
                        step="0.01"
                        min="0"
                        defaultValue={unit?.area_m2 ?? ''}
                    />
                </Field>
            </div>

            {administration ? (
                <input type="hidden" name="is_active" value="1" />
            ) : (
                <CheckboxField
                    id="is_active"
                    label="Activa"
                    hint="Una unidad inactiva no recibe cargos ni aparece en las listas para elegir."
                    defaultChecked={unit?.is_active ?? true}
                />
            )}
        </>
    );
}
