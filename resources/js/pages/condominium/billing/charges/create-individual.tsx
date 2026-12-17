import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { summary } from '@/routes/condominium/billing/charges';
import individual from '@/routes/condominium/billing/charges/individual';

type NumberOption = { value: number; label: string };

export default function ChargesCreateIndividual({
    accounts,
    units,
    unit_id,
    month,
}: {
    accounts: NumberOption[];
    units: NumberOption[];
    unit_id: number | null;
    month: string;
}) {
    const form = useForm({
        unit_id: unit_id ? String(unit_id) : '',
        account_id: accounts[0] ? String(accounts[0].value) : '',
        concept: '',
        amount: '',
        period: month,
        due_date: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(individual.store().url, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Cargo individual" />

            <form onSubmit={submit} className="max-w-3xl space-y-6 p-4">
                <Heading
                    title="Cargo individual"
                    description="Una multa o un cargo especial para una unidad, fuera de la generación del mes. Se asienta en el libro al guardarlo."
                />

                <div className="grid gap-6 sm:grid-cols-2">
                    <Field
                        id="unit_id"
                        label="Unidad"
                        error={form.errors.unit_id}
                    >
                        <NativeSelect
                            id="unit_id"
                            value={form.data.unit_id}
                            onChange={(event) =>
                                form.setData('unit_id', event.target.value)
                            }
                            required
                        >
                            <option value="">Elegí una unidad</option>
                            {units.map((unit) => (
                                <option key={unit.value} value={unit.value}>
                                    {unit.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        id="account_id"
                        label="Cuenta"
                        error={form.errors.account_id}
                    >
                        <NativeSelect
                            id="account_id"
                            value={form.data.account_id}
                            onChange={(event) =>
                                form.setData('account_id', event.target.value)
                            }
                            required
                        >
                            {accounts.map((account) => (
                                <option
                                    key={account.value}
                                    value={account.value}
                                >
                                    {account.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </div>

                <div className="grid gap-6 sm:grid-cols-3">
                    <div className="sm:col-span-2">
                        <Field
                            id="concept"
                            label="Concepto"
                            hint="Ej.: Multa por ruidos molestos."
                            error={form.errors.concept}
                        >
                            <Input
                                id="concept"
                                value={form.data.concept}
                                onChange={(event) =>
                                    form.setData('concept', event.target.value)
                                }
                                maxLength={150}
                                required
                            />
                        </Field>
                    </div>
                    <Field id="amount" label="Monto" error={form.errors.amount}>
                        <Input
                            id="amount"
                            inputMode="decimal"
                            placeholder="0.00"
                            value={form.data.amount}
                            onChange={(event) =>
                                form.setData('amount', event.target.value)
                            }
                            required
                        />
                    </Field>
                </div>

                <div className="grid gap-6 sm:grid-cols-3">
                    <Field id="period" label="Mes" error={form.errors.period}>
                        <Input
                            id="period"
                            type="month"
                            value={form.data.period}
                            onChange={(event) =>
                                form.setData('period', event.target.value)
                            }
                            required
                        />
                    </Field>
                    <Field
                        id="due_date"
                        label="Vencimiento"
                        hint="Si lo dejás vacío, vence el día de la cuenta en ese mes, o hoy si ya pasó."
                        error={form.errors.due_date}
                    >
                        <Input
                            id="due_date"
                            type="date"
                            value={form.data.due_date}
                            onChange={(event) =>
                                form.setData('due_date', event.target.value)
                            }
                        />
                    </Field>
                </div>

                <Button type="submit" disabled={form.processing}>
                    Crear cargo
                </Button>
            </form>
        </>
    );
}

ChargesCreateIndividual.layout = {
    breadcrumbs: [
        { title: 'Cargos', href: summary() },
        { title: 'Cargo individual', href: individual.create() },
    ],
};
