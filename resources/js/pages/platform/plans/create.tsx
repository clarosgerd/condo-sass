import { Form, Head } from '@inertiajs/react';
import PlanController from '@/actions/App/Modules/Tenancy/Http/Controllers/Platform/PlanController';
import Heading from '@/components/heading';
import { PlanFields } from '@/components/tenancy/plan-fields';
import { Button } from '@/components/ui/button';
import { create, index } from '@/routes/platform/plans';

export default function PlansCreate() {
    return (
        <>
            <Head title="Nuevo plan" />

            <div className="max-w-2xl space-y-6 p-4">
                <Heading
                    title="Nuevo plan"
                    description="Después lo elegís en cada administradora."
                />

                <Form {...PlanController.store.form()} className="space-y-6">
                    {({ processing, errors }) => (
                        <>
                            <PlanFields errors={errors} />
                            <Button disabled={processing}>Crear plan</Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

PlansCreate.layout = {
    breadcrumbs: [
        { title: 'Planes', href: index() },
        { title: 'Nuevo', href: create() },
    ],
};
