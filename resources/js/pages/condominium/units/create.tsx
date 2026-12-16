import { Form, Head } from '@inertiajs/react';
import UnitController from '@/actions/App/Modules/Tenancy/Http/Controllers/UnitController';
import Heading from '@/components/heading';
import { UnitFields } from '@/components/tenancy/unit-fields';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { create, index } from '@/routes/condominium/units';
import type { Option } from '@/types';

export default function UnitsCreate({ types }: { types: Option[] }) {
    const { unitLabel } = useTenant();

    return (
        <>
            <Head title={`Nueva ${unitLabel}`} />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading title={`Nueva ${unitLabel}`} />

                <Form {...UnitController.store.form()} className="space-y-6">
                    {({ processing, errors }) => (
                        <>
                            <UnitFields types={types} errors={errors} />
                            <Button disabled={processing}>Crear</Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

UnitsCreate.layout = {
    breadcrumbs: [
        { title: 'Unidades', href: index() },
        { title: 'Nueva', href: create() },
    ],
};
