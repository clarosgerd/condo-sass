import { Form, Head } from '@inertiajs/react';
import CondominiumSettingsController from '@/actions/App/Modules/Tenancy/Http/Controllers/CondominiumSettingsController';
import Heading from '@/components/heading';
import { CondominiumFields } from '@/components/tenancy/condominium-fields';
import { Button } from '@/components/ui/button';
import { edit } from '@/routes/condominium/settings';
import type { Condominium, CondominiumOptions } from '@/types';

export default function CondominiumSettings({
    condominium,
    options,
}: {
    condominium: Condominium;
    options: CondominiumOptions;
}) {
    return (
        <>
            <Head title="Ajustes del condominio" />

            <div className="max-w-2xl space-y-6 p-4">
                <Heading
                    title="Ajustes del condominio"
                    description={condominium.name}
                />

                <Form
                    {...CondominiumSettingsController.update.form()}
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

CondominiumSettings.layout = {
    breadcrumbs: [{ title: 'Ajustes del condominio', href: edit() }],
};
