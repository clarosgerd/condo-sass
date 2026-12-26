import { CheckboxField } from '@/components/tenancy/checkbox-field';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Input } from '@/components/ui/input';
import type { Option, Supplier } from '@/types';

/** EG1 (ACC-21): los campos de un proveedor, para el alta y la edición. */
export function SupplierFields({
    supplier,
    categories,
    errors,
}: {
    supplier?: Supplier;
    categories: Option[];
    errors: Partial<Record<string, string>>;
}) {
    return (
        <>
            <div className="grid gap-6 sm:grid-cols-3">
                <div className="sm:col-span-2">
                    <Field id="name" label="Nombre" error={errors.name}>
                        <Input
                            id="name"
                            name="name"
                            defaultValue={supplier?.name}
                            required
                            maxLength={120}
                        />
                    </Field>
                </div>
                <Field
                    id="nit"
                    label="NIT"
                    hint="Opcional. Solo números."
                    error={errors.nit}
                >
                    <Input
                        id="nit"
                        name="nit"
                        inputMode="numeric"
                        defaultValue={supplier?.nit ?? ''}
                        maxLength={20}
                    />
                </Field>
            </div>

            <div className="grid gap-6 sm:grid-cols-3">
                <Field
                    id="contact_name"
                    label="Contacto"
                    error={errors.contact_name}
                >
                    <Input
                        id="contact_name"
                        name="contact_name"
                        defaultValue={supplier?.contact_name ?? ''}
                        maxLength={120}
                    />
                </Field>
                <Field id="phone" label="Teléfono" error={errors.phone}>
                    <Input
                        id="phone"
                        name="phone"
                        type="tel"
                        defaultValue={supplier?.phone ?? ''}
                        maxLength={30}
                    />
                </Field>
                <Field id="email" label="Correo" error={errors.email}>
                    <Input
                        id="email"
                        name="email"
                        type="email"
                        defaultValue={supplier?.email ?? ''}
                        maxLength={120}
                    />
                </Field>
            </div>

            <Field
                id="category"
                label="Rubro"
                hint="Opcional. Hace falta para recomendarlo."
                error={errors.category}
            >
                <NativeSelect
                    id="category"
                    name="category"
                    defaultValue={supplier?.category ?? ''}
                >
                    <option value="">Sin rubro</option>
                    {categories.map((category) => (
                        <option key={category.value} value={category.value}>
                            {category.label}
                        </option>
                    ))}
                </NativeSelect>
            </Field>

            <Field
                id="notes"
                label="Notas"
                hint="Internas: no las ven los residentes."
                error={errors.notes}
            >
                <Input
                    id="notes"
                    name="notes"
                    defaultValue={supplier?.notes ?? ''}
                    maxLength={500}
                />
            </Field>

            {/* SD1 (ACC-21): la lista que ven los residentes. */}
            <div className="space-y-4 rounded-lg border p-4">
                <CheckboxField
                    id="recommended"
                    label="Recomendarlo a los residentes"
                    hint="Lo ven en Comunidad → Proveedores recomendados, con el nombre, el contacto, el teléfono y la nota de abajo. Nunca el NIT, el correo, las notas internas ni los egresos."
                    defaultChecked={supplier?.recommended ?? false}
                />
                <Field
                    id="public_note"
                    label="Nota para los residentes (opcional)"
                    error={errors.public_note}
                >
                    <Input
                        id="public_note"
                        name="public_note"
                        defaultValue={supplier?.public_note ?? ''}
                        maxLength={300}
                        placeholder="Atiende fines de semana. Pedir presupuesto antes."
                    />
                </Field>
            </div>

            <CheckboxField
                id="is_active"
                label="Activo"
                hint="Uno inactivo no se ofrece al registrar egresos; los que ya tiene quedan."
                defaultChecked={supplier?.is_active ?? true}
            />
        </>
    );
}
