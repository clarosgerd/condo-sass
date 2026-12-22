import { Form, Head } from '@inertiajs/react';
import OrganizationCondominiumController from '@/actions/App/Modules/Tenancy/Http/Controllers/OrganizationCondominiumController';
import Heading from '@/components/heading';
import { CondominiumFields } from '@/components/tenancy/condominium-fields';
import { Button } from '@/components/ui/button';
import { guide } from '@/routes/organization';
import type { CondominiumOptions } from '@/types';

type OrganizationRef = { id: number; name: string; country: string };

/** X5: la administradora crea su condominio. */
export default function OrganizationCondominiumsCreate({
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
                    description={`De ${organization.name}. Quedás como su administrador.`}
                />

                <Form
                    {...OrganizationCondominiumController.store.form(
                        organization.id,
                    )}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <CondominiumFields
                                options={options}
                                errors={errors}
                                defaultCountry={organization.country}
                            />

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

OrganizationCondominiumsCreate.layout = (props: {
    organization: OrganizationRef;
}) => ({
    breadcrumbs: [
        { title: 'Primeros pasos', href: guide(props.organization.id) },
        { title: 'Nuevo condominio', href: '#' },
    ],
});
