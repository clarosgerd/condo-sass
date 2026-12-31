import { Form, Head, router } from '@inertiajs/react';
import UtilityProviderController from '@/actions/App/Modules/Billing/Http/Controllers/Platform/UtilityProviderController';
import { UtilityProviderFields } from '@/components/billing/utility-provider-fields';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { destroy, edit, index } from '@/routes/platform/utility-providers';
import type {
    UtilityProviderOptions,
    UtilityProviderRow,
} from '@/types/utilities';

/** SC2 (doc 23): editar una empresa del catálogo; una en uso no se borra, se desactiva. */
export default function UtilityProvidersEdit({
    provider,
    in_use,
    options,
}: {
    provider: UtilityProviderRow;
    in_use: boolean;
    options: UtilityProviderOptions;
}) {
    const remove = () => {
        if (confirm(`¿Borrar ${provider.name}?`)) {
            router.delete(destroy(provider.id).url);
        }
    };

    return (
        <>
            <Head title={provider.name} />

            <div className="max-w-2xl space-y-10 p-4">
                <section className="space-y-6">
                    <Heading
                        title={provider.name}
                        description={`${provider.service_label} · ${provider.city_label}`}
                    />

                    <Form
                        {...UtilityProviderController.update.form(provider.id)}
                        options={{ preserveScroll: true }}
                        className="space-y-6"
                    >
                        {({ processing, errors }) => (
                            <>
                                <UtilityProviderFields
                                    provider={provider}
                                    options={options}
                                    errors={errors}
                                />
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
                            in_use
                                ? 'La usan medidores o facturas: no se puede borrar. Desactivala para dejar de ofrecerla.'
                                : 'Ningún medidor ni factura la usa.'
                        }
                    />
                    <Button
                        variant="destructive"
                        onClick={remove}
                        disabled={in_use}
                    >
                        Borrar empresa
                    </Button>
                </section>
            </div>
        </>
    );
}

UtilityProvidersEdit.layout = (props: { provider: UtilityProviderRow }) => ({
    breadcrumbs: [
        { title: 'Empresas de servicios', href: index() },
        { title: props.provider.name, href: edit(props.provider.id) },
    ],
});
