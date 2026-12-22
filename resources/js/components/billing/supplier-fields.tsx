import { CheckboxField } from '@/components/tenancy/checkbox-field';
import { Field } from '@/components/tenancy/field';
import { Input } from '@/components/ui/input';
import type { Supplier } from '@/types';

/** EG1 (ACC-21): los campos de un proveedor, para el alta y la edición. */
export function SupplierFields({
    supplier,
    errors,
}: {
    supplier?: Supplier;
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

            <Field id="notes" label="Notas" error={errors.notes}>
                <Input
                    id="notes"
                    name="notes"
                    defaultValue={supplier?.notes ?? ''}
                    maxLength={500}
                />
            </Field>

            <CheckboxField
                id="is_active"
                label="Activo"
                hint="Uno inactivo no se ofrece al registrar egresos; los que ya tiene quedan."
                defaultChecked={supplier?.is_active ?? true}
            />
        </>
    );
}
