import { Form, Head } from '@inertiajs/react';
import CondominiumController from '@/actions/App/Modules/Tenancy/Http/Controllers/Platform/CondominiumController';
import Heading from '@/components/heading';
import { CondominiumFields } from '@/components/tenancy/condominium-fields';
import { Button } from '@/components/ui/button';
import { edit as editCondominium } from '@/routes/platform/condominiums';
import { edit, index } from '@/routes/platform/organizations';
import type { Condominium, CondominiumOptions } from '@/types';

type OrganizationRef = { id: number; name: string };

export default function CondominiumsEdit({
    organization,
    condominium,
    options,
}: {
    organization: OrganizationRef;
    condominium: Condominium;
    options: CondominiumOptions;
}) {
    return (
        <>
            <Head title={condominium.name} />

            <div className="max-w-2xl space-y-6 p-4">
                <Heading
                    title={condominium.name}
                    description={`De ${organization.name}.`}
                />

                <Form
                    {...CondominiumController.update.form(condominium.id)}
                    options={{ preserveScroll: true }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <CondominiumFields
                                condominium={condominium}
                                options={options}
                                errors={errors}
                            />
                            <Button disabled={processing}>Guardar</Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

CondominiumsEdit.layout = (props: {
    organization: OrganizationRef;
    condominium: Condominium;
}) => ({
    breadcrumbs: [
        { title: 'Administradoras', href: index() },
        { title: props.organization.name, href: edit(props.organization.id) },
        {
            title: props.condominium.name,
            href: editCondominium(props.condominium.id),
        },
    ],
});
