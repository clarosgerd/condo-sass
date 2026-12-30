import { Form, Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import AccountController from '@/actions/App/Modules/Billing/Http/Controllers/AccountController';
import { AccountFields } from '@/components/billing/account-fields';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    destroy,
    edit,
    index,
    lateFee,
} from '@/routes/condominium/billing/accounts';
import type { Account, LateFeeRuleForm, Option } from '@/types';

type NumberOption = { value: number; label: string };

export default function AccountsEdit({
    account,
    types,
    services,
    can,
    late_fee_rule,
    fee_accounts,
    fee_types,
    is_fee_account,
}: {
    account: Account;
    types: Option[];
    services: Option[];
    can: { delete: boolean; late_fee: boolean };
    late_fee_rule: LateFeeRuleForm | null;
    fee_accounts: NumberOption[];
    fee_types: Option[];
    is_fee_account: boolean;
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
                                    services={services}
                                    errors={errors}
                                />
                                <Button disabled={processing}>Guardar</Button>
                            </>
                        )}
                    </Form>
                </section>

                {can.late_fee && account.type === 'income' && (
                    <LateFeeSection
                        account={account}
                        rule={late_fee_rule}
                        feeAccounts={fee_accounts}
                        feeTypes={fee_types}
                        isFeeAccount={is_fee_account}
                    />
                )}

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

function LateFeeSection({
    account,
    rule,
    feeAccounts,
    feeTypes,
    isFeeAccount,
}: {
    account: Account;
    rule: LateFeeRuleForm | null;
    feeAccounts: NumberOption[];
    feeTypes: Option[];
    isFeeAccount: boolean;
}) {
    const form = useForm({
        fee_account_id: rule ? String(rule.fee_account_id) : '',
        grace_days: String(rule?.grace_days ?? 5),
        type: rule?.type ?? 'percent',
        value: rule?.value ?? '',
        is_active: rule?.is_active ?? true,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(lateFee(account.id).url, { preserveScroll: true });
    };

    if (isFeeAccount) {
        return (
            <section className="space-y-2 rounded-lg border p-4">
                <Heading
                    variant="small"
                    title="Mora"
                    description={`En ${account.code} se cargan las multas por mora de otra cuenta: las multas no generan multas.`}
                />
            </section>
        );
    }

    return (
        <form onSubmit={submit} className="space-y-4 rounded-lg border p-4">
            <Heading
                variant="small"
                title="Mora"
                description="Pasados los días de gracia desde el vencimiento, cada cargo impago de esta cuenta genera una multa, una sola vez, como cargo aparte. El proceso corre cada mañana y avisa por correo al responsable de pago."
            />
            {feeAccounts.length === 0 && rule === null ? (
                <p className="text-sm text-muted-foreground">
                    Para cargar multas hace falta otra cuenta de ingreso activa
                    (por ejemplo, MULTA · Multas por mora).
                </p>
            ) : (
                <>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="late_fee_fee_account_id"
                            label="Cuenta de las multas"
                            error={form.errors.fee_account_id}
                        >
                            <NativeSelect
                                id="late_fee_fee_account_id"
                                value={form.data.fee_account_id}
                                onChange={(event) =>
                                    form.setData(
                                        'fee_account_id',
                                        event.target.value,
                                    )
                                }
                                required
                            >
                                <option value="">Elegí una cuenta</option>
                                {feeAccounts.map((fee) => (
                                    <option key={fee.value} value={fee.value}>
                                        {fee.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field
                            id="late_fee_grace_days"
                            label="Días de gracia"
                            hint="Después del vencimiento, antes de la multa."
                            error={form.errors.grace_days}
                        >
                            <Input
                                id="late_fee_grace_days"
                                type="number"
                                min={0}
                                max={90}
                                value={form.data.grace_days}
                                onChange={(event) =>
                                    form.setData(
                                        'grace_days',
                                        event.target.value,
                                    )
                                }
                                required
                            />
                        </Field>
                        <Field
                            id="late_fee_type"
                            label="Multa"
                            error={form.errors.type}
                        >
                            <NativeSelect
                                id="late_fee_type"
                                value={form.data.type}
                                onChange={(event) =>
                                    form.setData(
                                        'type',
                                        event.target
                                            .value as LateFeeRuleForm['type'],
                                    )
                                }
                            >
                                {feeTypes.map((type) => (
                                    <option key={type.value} value={type.value}>
                                        {type.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field
                            id="late_fee_value"
                            label={
                                form.data.type === 'percent'
                                    ? 'Porcentaje (%)'
                                    : 'Monto (Bs.)'
                            }
                            error={form.errors.value}
                        >
                            <Input
                                id="late_fee_value"
                                inputMode="decimal"
                                placeholder={
                                    form.data.type === 'percent' ? '2,5' : '50'
                                }
                                value={form.data.value}
                                onChange={(event) =>
                                    form.setData('value', event.target.value)
                                }
                                required
                            />
                        </Field>
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={form.data.is_active}
                            onChange={(event) =>
                                form.setData('is_active', event.target.checked)
                            }
                            className="size-4 rounded border-input accent-primary"
                        />
                        Activa: cargar multas nuevas
                    </label>
                    <Button type="submit" disabled={form.processing}>
                        Guardar regla de mora
                    </Button>
                </>
            )}
        </form>
    );
}

AccountsEdit.layout = (props: { account: Account }) => ({
    breadcrumbs: [
        { title: 'Cuentas', href: index() },
        { title: props.account.code, href: edit(props.account.id) },
    ],
});
