import { Form, Head } from '@inertiajs/react';
import AccountController from '@/actions/App/Modules/Billing/Http/Controllers/AccountController';
import { AccountFields } from '@/components/billing/account-fields';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { create, index } from '@/routes/condominium/billing/accounts';
import type { Option } from '@/types';

export default function AccountsCreate({
    types,
    services,
}: {
    types: Option[];
    services: Option[];
}) {
    return (
        <>
            <Head title="Nueva cuenta" />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading title="Nueva cuenta" />

                <Form {...AccountController.store.form()} className="space-y-6">
                    {({ processing, errors }) => (
                        <>
                            <AccountFields
                                types={types}
                                services={services}
                                errors={errors}
                            />
                            <Button disabled={processing}>Crear</Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

AccountsCreate.layout = {
    breadcrumbs: [
        { title: 'Cuentas', href: index() },
        { title: 'Nueva', href: create() },
    ],
};
