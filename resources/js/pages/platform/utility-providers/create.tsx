import { Form, Head } from '@inertiajs/react';
import UtilityProviderController from '@/actions/App/Modules/Billing/Http/Controllers/Platform/UtilityProviderController';
import { UtilityProviderFields } from '@/components/billing/utility-provider-fields';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { create, index } from '@/routes/platform/utility-providers';
import type { UtilityProviderOptions } from '@/types/utilities';

/** SC2 (doc 23): sumar una empresa al catálogo, con los datos de una factura real. */
export default function UtilityProvidersCreate({
    options,
}: {
    options: UtilityProviderOptions;
}) {
    return (
        <>
            <Head title="Nueva empresa de servicios" />

            <div className="max-w-2xl space-y-6 p-4">
                <Heading
                    title="Nueva empresa de servicios"
                    description="Copiá el NIT, la razón social y el nombre del número de suministro de una factura real. Aparece enseguida en Medidores de su ciudad y en la lectura con IA."
                />

                <Form
                    {...UtilityProviderController.store.form()}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <UtilityProviderFields
                                options={options}
                                errors={errors}
                            />
                            <Button disabled={processing}>Crear empresa</Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

UtilityProvidersCreate.layout = {
    breadcrumbs: [
        { title: 'Empresas de servicios', href: index() },
        { title: 'Nueva', href: create() },
    ],
};
