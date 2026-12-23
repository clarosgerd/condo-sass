import { Form, Head, router } from '@inertiajs/react';
import ExpenseTemplateController from '@/actions/App/Modules/Billing/Http/Controllers/ExpenseTemplateController';
import type { FixedExpenseTemplate } from '@/components/billing/fixed-expense-fields';
import { FixedExpenseFields } from '@/components/billing/fixed-expense-fields';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { index as expenses } from '@/routes/condominium/billing/expenses';
import {
    destroy,
    edit,
    index,
} from '@/routes/condominium/billing/fixed-expenses';

type NumberOption = { value: number; label: string };
type Option = { value: string; label: string };

export default function FixedExpensesEdit({
    template,
    accounts,
    suppliers,
    staff,
    methods,
    can,
}: {
    template: FixedExpenseTemplate;
    accounts: NumberOption[];
    suppliers: NumberOption[];
    staff: NumberOption[];
    methods: Option[];
    can: { delete: boolean };
}) {
    const remove = () => {
        if (confirm(`¿Eliminar el gasto fijo «${template.description}»?`)) {
            router.delete(destroy(template.id).url);
        }
    };

    return (
        <>
            <Head title={template.description} />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading
                    title={template.description}
                    description="Los cambios valen para los meses que todavía no se cargaron; los egresos ya registrados no cambian."
                />

                <Form
                    {...ExpenseTemplateController.update.form(template.id)}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <FixedExpenseFields
                                template={template}
                                accounts={accounts}
                                suppliers={suppliers}
                                staff={staff}
                                methods={methods}
                                errors={errors}
                            />
                            <Button disabled={processing}>Guardar</Button>
                        </>
                    )}
                </Form>

                {can.delete && (
                    <div className="space-y-2 rounded-lg border p-4 text-sm">
                        <p className="text-muted-foreground">
                            Si ya no corresponde, alcanza con desmarcar
                            «Activo». Al eliminarlo, los egresos que generó
                            siguen registrados.
                        </p>
                        <Button variant="destructive" onClick={remove}>
                            Eliminar gasto fijo
                        </Button>
                    </div>
                )}
            </div>
        </>
    );
}

FixedExpensesEdit.layout = (props: { template: FixedExpenseTemplate }) => ({
    breadcrumbs: [
        { title: 'Egresos', href: expenses() },
        { title: 'Gastos fijos', href: index() },
        { title: props.template.description, href: edit(props.template.id) },
    ],
});
