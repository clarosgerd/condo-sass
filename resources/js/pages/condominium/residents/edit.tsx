import { Form, Head } from '@inertiajs/react';
import UnitResidentController from '@/actions/App/Modules/Tenancy/Http/Controllers/UnitResidentController';
import Heading from '@/components/heading';
import { ResidentFields } from '@/components/tenancy/resident-fields';
import { Button } from '@/components/ui/button';
import { edit } from '@/routes/condominium/residents';
import { index, show } from '@/routes/condominium/units';
import type { Option, Resident } from '@/types';

type UnitRef = { id: number; code: string };

export default function ResidentsEdit({
    unit,
    resident,
    relations,
}: {
    unit: UnitRef;
    resident: Resident;
    relations: Option[];
}) {
    return (
        <>
            <Head title={resident.name} />

            <div className="max-w-2xl space-y-6 p-4">
                <Heading
                    title={resident.name}
                    description={`${resident.email} · ${unit.code}`}
                />

                <Form
                    {...UnitResidentController.update.form({
                        unit: unit.id,
                        resident: resident.id,
                    })}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <ResidentFields
                                resident={resident}
                                relations={relations}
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

ResidentsEdit.layout = (props: { unit: UnitRef; resident: Resident }) => ({
    breadcrumbs: [
        { title: 'Unidades', href: index() },
        { title: props.unit.code, href: show(props.unit.id) },
        {
            title: props.resident.name,
            href: edit({ unit: props.unit.id, resident: props.resident.id }),
        },
    ],
});
