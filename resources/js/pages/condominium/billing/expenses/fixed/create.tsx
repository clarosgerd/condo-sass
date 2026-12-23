import { Form, Head, Link } from '@inertiajs/react';
import ExpenseTemplateController from '@/actions/App/Modules/Billing/Http/Controllers/ExpenseTemplateController';
import { FixedExpenseFields } from '@/components/billing/fixed-expense-fields';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { create as createAccount } from '@/routes/condominium/billing/accounts';
import { index as expenses } from '@/routes/condominium/billing/expenses';
import { create, index } from '@/routes/condominium/billing/fixed-expenses';

type NumberOption = { value: number; label: string };
type Option = { value: string; label: string };

export default function FixedExpensesCreate({
    accounts,
    suppliers,
    staff,
    methods,
}: {
    accounts: NumberOption[];
    suppliers: NumberOption[];
    staff: NumberOption[];
    methods: Option[];
}) {
    return (
        <>
            <Head title="Nuevo gasto fijo" />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading
                    title="Nuevo gasto fijo"
                    description="Un gasto que se repite cada mes. No se registra solo: cada mes aparece en la carga para revisarlo y confirmarlo."
                />

                {accounts.length === 0 ? (
                    <div className="space-y-3 text-sm">
                        <p className="text-muted-foreground">
                            Todavía no hay cuentas de egreso activas.
                        </p>
                        <Button asChild>
                            <Link href={createAccount()}>
                                Crear una cuenta de egreso
                            </Link>
                        </Button>
                    </div>
                ) : (
                    <Form
                        {...ExpenseTemplateController.store.form()}
                        className="space-y-6"
                    >
                        {({ processing, errors }) => (
                            <>
                                <FixedExpenseFields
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
                )}
            </div>
        </>
    );
}

FixedExpensesCreate.layout = {
    breadcrumbs: [
        { title: 'Egresos', href: expenses() },
        { title: 'Gastos fijos', href: index() },
        { title: 'Nuevo', href: create() },
    ],
};
