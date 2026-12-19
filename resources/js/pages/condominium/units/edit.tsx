import { Form, Head } from '@inertiajs/react';
import UnitController from '@/actions/App/Modules/Tenancy/Http/Controllers/UnitController';
import Heading from '@/components/heading';
import { UnitFields } from '@/components/tenancy/unit-fields';
import { Button } from '@/components/ui/button';
import { edit, index, show } from '@/routes/condominium/units';
import type { Option, Unit } from '@/types';

export default function UnitsEdit({
    unit,
    types,
}: {
    unit: Unit;
    types: Option[];
}) {
    return (
        <>
            <Head title={`Editar ${unit.code}`} />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading
                    title={`Editar ${unit.code}`}
                    description={
                        unit.is_administration
                            ? 'Unidad del sistema: no cambia de tipo ni se desactiva.'
                            : undefined
                    }
                />

                <Form
                    {...UnitController.update.form(unit.id)}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <UnitFields
                                unit={unit}
                                types={types}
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

UnitsEdit.layout = (props: { unit: Unit }) => ({
    breadcrumbs: [
        { title: 'Unidades', href: index() },
        { title: props.unit.code, href: show(props.unit.id) },
        { title: 'Editar', href: edit(props.unit.id) },
    ],
});
