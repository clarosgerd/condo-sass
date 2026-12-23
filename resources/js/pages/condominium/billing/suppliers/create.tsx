import { Form, Head } from '@inertiajs/react';
import SupplierController from '@/actions/App/Modules/Billing/Http/Controllers/SupplierController';
import { SupplierFields } from '@/components/billing/supplier-fields';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { create, index } from '@/routes/condominium/billing/suppliers';

export default function SuppliersCreate() {
    return (
        <>
            <Head title="Nuevo proveedor" />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading title="Nuevo proveedor" />

                <Form
                    {...SupplierController.store.form()}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <SupplierFields errors={errors} />
                            <Button disabled={processing}>Crear</Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

SuppliersCreate.layout = {
    breadcrumbs: [
        { title: 'Proveedores', href: index() },
        { title: 'Nuevo', href: create() },
    ],
};
