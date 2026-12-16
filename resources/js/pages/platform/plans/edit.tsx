import { Form, Head, router } from '@inertiajs/react';
import PlanController from '@/actions/App/Modules/Tenancy/Http/Controllers/Platform/PlanController';
import Heading from '@/components/heading';
import { PlanFields } from '@/components/tenancy/plan-fields';
import { Button } from '@/components/ui/button';
import { destroy, edit, index } from '@/routes/platform/plans';
import type { Plan } from '@/types';

export default function PlansEdit({
    plan,
    organizations_count,
}: {
    plan: Plan;
    organizations_count: number;
}) {
    const remove = () => {
        if (confirm(`¿Borrar el plan ${plan.name}?`)) {
            router.delete(destroy(plan.id).url);
        }
    };

    return (
        <>
            <Head title={plan.name} />

            <div className="max-w-2xl space-y-10 p-4">
                <section className="space-y-6">
                    <Heading
                        title={plan.name}
                        description={
                            organizations_count === 1
                                ? 'Lo usa 1 administradora.'
                                : `Lo usan ${organizations_count} administradoras.`
                        }
                    />

                    <Form
                        {...PlanController.update.form(plan.id)}
                        options={{ preserveScroll: true }}
                        className="space-y-6"
                    >
                        {({ processing, errors }) => (
                            <>
                                <PlanFields plan={plan} errors={errors} />
                                <Button disabled={processing}>Guardar</Button>
                            </>
                        )}
                    </Form>
                </section>

                <section className="space-y-4 rounded-lg border p-4">
                    <Heading
                        variant="small"
                        title="Borrar"
                        description={
                            organizations_count === 0
                                ? 'Ninguna administradora lo usa.'
                                : 'No se puede borrar mientras alguna administradora lo use: desactivalo para dejar de ofrecerlo.'
                        }
                    />
                    <Button
                        variant="destructive"
                        onClick={remove}
                        disabled={organizations_count > 0}
                    >
                        Borrar plan
                    </Button>
                </section>
            </div>
        </>
    );
}

PlansEdit.layout = (props: { plan: Plan }) => ({
    breadcrumbs: [
        { title: 'Planes', href: index() },
        { title: props.plan.name, href: edit(props.plan.id) },
    ],
});
