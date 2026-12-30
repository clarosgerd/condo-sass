import { Form, Head, router } from '@inertiajs/react';
import SupplierController from '@/actions/App/Modules/Billing/Http/Controllers/SupplierController';
import { SupplierFields } from '@/components/billing/supplier-fields';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { destroy, edit, index } from '@/routes/condominium/billing/suppliers';
import type { Option, Supplier } from '@/types';

export default function SuppliersEdit({
    supplier,
    categories,
    can,
}: {
    supplier: Supplier;
    categories: Option[];
    can: { delete: boolean };
}) {
    const remove = () => {
        if (confirm(`¿Borrar a ${supplier.name}?`)) {
            router.delete(destroy(supplier.id).url);
        }
    };

    return (
        <>
            <Head title={supplier.name} />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading title={supplier.name} />

                <Form
                    {...SupplierController.update.form(supplier.id)}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <SupplierFields
                                supplier={supplier}
                                categories={categories}
                                errors={errors}
                            />
                            <Button disabled={processing}>Guardar</Button>
                        </>
                    )}
                </Form>

                <div className="space-y-2 rounded-lg border p-4 text-sm">
                    {can.delete ? (
                        <>
                            <p className="text-muted-foreground">
                                No tiene egresos: se puede borrar.
                            </p>
                            <Button variant="destructive" onClick={remove}>
                                Borrar proveedor
                            </Button>
                        </>
                    ) : (
                        <p className="text-muted-foreground">
                            Tiene egresos, así que no se borra. Para que no se
                            ofrezca más, desmarcá «Activo».
                        </p>
                    )}
                </div>
            </div>
        </>
    );
}

SuppliersEdit.layout = (props: { supplier: Supplier }) => ({
    breadcrumbs: [
        { title: 'Proveedores', href: index() },
        { title: props.supplier.name, href: edit(props.supplier.id) },
    ],
});
