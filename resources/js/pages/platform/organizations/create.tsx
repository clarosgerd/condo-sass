import { Form, Head } from '@inertiajs/react';
import OrganizationController from '@/actions/App/Modules/Tenancy/Http/Controllers/Platform/OrganizationController';
import Heading from '@/components/heading';
import { OrganizationFields } from '@/components/tenancy/organization-fields';
import { Button } from '@/components/ui/button';
import { create, index } from '@/routes/platform/organizations';
import type { PlanOption } from '@/types';

export default function OrganizationsCreate({
    plans,
}: {
    plans: PlanOption[];
}) {
    return (
        <>
            <Head title="Nueva administradora" />

            <div className="max-w-2xl space-y-6 p-4">
                <Heading
                    title="Nueva administradora"
                    description="Nace activa. Después le agregás sus condominios."
                />

                <Form
                    {...OrganizationController.store.form()}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <OrganizationFields plans={plans} errors={errors} />
                            <Button disabled={processing}>
                                Crear administradora
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

OrganizationsCreate.layout = {
    breadcrumbs: [
        { title: 'Administradoras', href: index() },
        { title: 'Nueva', href: create() },
    ],
};
