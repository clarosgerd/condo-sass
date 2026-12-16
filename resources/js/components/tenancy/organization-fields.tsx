import { Input } from '@/components/ui/input';
import { Field } from '@/components/tenancy/field';
import type { Organization } from '@/types';

export function OrganizationFields({
    organization,
    errors,
}: {
    organization?: Organization;
    errors: Partial<Record<string, string>>;
}) {
    return (
        <>
            <Field id="name" label="Nombre" error={errors.name}>
                <Input
                    id="name"
                    name="name"
                    defaultValue={organization?.name}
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
                        defaultValue={organization?.country ?? 'BO'}
                        required
                        minLength={2}
                        maxLength={2}
                        className="uppercase"
                    />
                </Field>

                <Field id="plan" label="Plan" error={errors.plan}>
                    <Input
                        id="plan"
                        name="plan"
                        defaultValue={organization?.plan ?? ''}
                        maxLength={60}
                    />
                </Field>
            </div>

            <Field
                id="contact_email"
                label="Correo de contacto"
                error={errors.contact_email}
            >
                <Input
                    id="contact_email"
                    name="contact_email"
                    type="email"
                    defaultValue={organization?.contact_email ?? ''}
                />
            </Field>
        </>
    );
}
