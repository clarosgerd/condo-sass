import { Form, Head } from '@inertiajs/react';
import CondominiumController from '@/actions/App/Modules/Tenancy/Http/Controllers/Platform/CondominiumController';
import Heading from '@/components/heading';
import { CondominiumFields } from '@/components/tenancy/condominium-fields';
import { Field } from '@/components/tenancy/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { edit, index } from '@/routes/platform/organizations';
import type { CondominiumOptions } from '@/types';

type OrganizationRef = { id: number; name: string; country: string };

export default function CondominiumsCreate({
    organization,
    options,
}: {
    organization: OrganizationRef;
    options: CondominiumOptions;
}) {
    return (
        <>
            <Head title="Nuevo condominio" />

            <div className="max-w-2xl space-y-6 p-4">
                <Heading
                    title="Nuevo condominio"
                    description={`De ${organization.name}.`}
                />

                <Form
                    {...CondominiumController.store.form(organization.id)}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <CondominiumFields
                                options={options}
                                errors={errors}
                                defaultCountry={organization.country}
                            />

                            <Field
                                id="admin_email"
                                label="Correo del administrador (opcional)"
                                hint="Un usuario ya registrado. Entra al condominio con el rol de administrador."
                                error={errors.admin_email}
                            >
                                <Input
                                    id="admin_email"
                                    name="admin_email"
                                    type="email"
                                />
                            </Field>

                            <Button disabled={processing}>
                                Crear condominio
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

CondominiumsCreate.layout = (props: { organization: OrganizationRef }) => ({
    breadcrumbs: [
        { title: 'Administradoras', href: index() },
        { title: props.organization.name, href: edit(props.organization.id) },
        { title: 'Nuevo condominio', href: '#' },
    ],
});
