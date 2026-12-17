import { Form, Head, router } from '@inertiajs/react';
import AccountController from '@/actions/App/Modules/Billing/Http/Controllers/AccountController';
import { AccountFields } from '@/components/billing/account-fields';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { destroy, edit, index } from '@/routes/condominium/billing/accounts';
import type { Account, Option } from '@/types';

export default function AccountsEdit({
    account,
    types,
    can,
}: {
    account: Account;
    types: Option[];
    can: { delete: boolean };
}) {
    const remove = () => {
        if (confirm(`¿Borrar la cuenta ${account.code}?`)) {
            router.delete(destroy(account.id).url);
        }
    };

    return (
        <>
            <Head title={account.code} />

            <div className="max-w-3xl space-y-10 p-4">
                <section className="space-y-6">
                    <Heading title={`${account.code} · ${account.name}`} />

                    <Form
                        {...AccountController.update.form(account.id)}
                        options={{ preserveScroll: true }}
                        className="space-y-6"
                    >
                        {({ processing, errors }) => (
                            <>
                                <AccountFields
                                    account={account}
                                    types={types}
                                    errors={errors}
                                />
                                <Button disabled={processing}>Guardar</Button>
                            </>
                        )}
                    </Form>
                </section>

                {can.delete && (
                    <section className="space-y-4 rounded-lg border p-4">
                        <Heading
                            variant="small"
                            title="Borrar"
                            description="Si la cuenta ya tiene movimientos, desactivala en lugar de borrarla."
                        />
                        <Button variant="destructive" onClick={remove}>
                            Borrar cuenta
                        </Button>
                    </section>
                )}
            </div>
        </>
    );
}

AccountsEdit.layout = (props: { account: Account }) => ({
    breadcrumbs: [
        { title: 'Cuentas', href: index() },
        { title: props.account.code, href: edit(props.account.id) },
    ],
});
