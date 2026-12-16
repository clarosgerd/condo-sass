import { Form, Head } from '@inertiajs/react';
import UnitResidentController from '@/actions/App/Modules/Tenancy/Http/Controllers/UnitResidentController';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { ResidentFields } from '@/components/tenancy/resident-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { create } from '@/routes/condominium/residents';
import { index, show } from '@/routes/condominium/units';
import type { Option } from '@/types';

type UnitRef = { id: number; code: string };

export default function ResidentsCreate({
    unit,
    relations,
}: {
    unit: UnitRef;
    relations: Option[];
}) {
    return (
        <>
            <Head title={`Agregar residente a ${unit.code}`} />

            <div className="max-w-2xl space-y-6 p-4">
                <Heading
                    title={`Agregar residente a ${unit.code}`}
                    description="Si la persona ya tiene cuenta, se usa esa. Si no, se le crea una: entra con «olvidé mi contraseña»."
                />

                <Form
                    {...UnitResidentController.store.form(unit.id)}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-6 sm:grid-cols-2">
                                <Field
                                    id="name"
                                    label="Nombre"
                                    error={errors.name}
                                >
                                    <Input
                                        id="name"
                                        name="name"
                                        required
                                        maxLength={120}
                                        autoComplete="off"
                                    />
                                </Field>
                                <Field
                                    id="email"
                                    label="Correo"
                                    error={errors.email}
                                >
                                    <Input
                                        id="email"
                                        name="email"
                                        type="email"
                                        required
                                        autoComplete="off"
                                    />
                                </Field>
                            </div>

                            <ResidentFields
                                relations={relations}
                                errors={errors}
                            />

                            <Button disabled={processing}>Agregar</Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

ResidentsCreate.layout = (props: { unit: UnitRef }) => ({
    breadcrumbs: [
        { title: 'Unidades', href: index() },
        { title: props.unit.code, href: show(props.unit.id) },
        { title: 'Agregar residente', href: create(props.unit.id) },
    ],
});
