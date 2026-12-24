import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { TreasuryField } from '@/components/billing/treasury-field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import type { TreasuryForms } from '@/lib/treasuries';
import { formatDate, formatMoney } from '@/lib/format';
import { toMinor } from '@/lib/rates';
import { create, index, store } from '@/routes/condominium/billing/payments';
import type { OpenCharge } from '@/types';

type NumberOption = { value: number; label: string };
type Option = { value: string; label: string };

/** Lo mismo que hace el servidor: cubre los cargos del más antiguo al más nuevo. */
function plan(charges: OpenCharge[], amount: number) {
    let left = amount;
    const covered = charges.map((charge) => {
        const applied = Math.min(charge.balance, left);
        left -= applied;

        return { charge, applied };
    });

    return { covered, left };
}

export default function PaymentsCreate({
    units,
    methods,
    treasuries,
    unit_id,
    today,
    open_charges,
    credit,
    receipt_max_kb,
}: {
    units: NumberOption[];
    methods: Option[];
    treasuries: TreasuryForms;
    unit_id: number | null;
    today: string;
    open_charges: OpenCharge[];
    credit: number;
    receipt_max_kb: number;
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const form = useForm<{
        unit_id: string;
        method: string;
        treasury_id: string;
        amount: string;
        paid_on: string;
        reference: string;
        notes: string;
        receipt: File | null;
    }>({
        unit_id: unit_id ? String(unit_id) : '',
        method: methods[0]?.value ?? 'cash',
        treasury_id: '',
        amount: '',
        paid_on: today,
        reference: '',
        notes: '',
        receipt: null,
    });

    const chooseUnit = (value: string) => {
        form.setData('unit_id', value);
        router.get(create().url, value ? { unidad: value } : {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['unit_id', 'open_charges', 'credit'],
        });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store().url, { preserveScroll: true, forceFormData: true });
    };

    const amount = toMinor(form.data.amount);
    const debt = open_charges.reduce((sum, charge) => sum + charge.balance, 0);
    const preview = amount ? plan(open_charges, amount) : null;

    return (
        <>
            <Head title="Registrar abono" />

            <form onSubmit={submit} className="max-w-3xl space-y-6 p-4">
                <Heading
                    title="Registrar abono"
                    description="Se asigna a los cargos abiertos de la unidad, del más antiguo al más nuevo. Lo que sobra queda a favor y cubre los cargos que lleguen después."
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
                            onChange={(event) => chooseUnit(event.target.value)}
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
                        id="method"
                        label="Forma de pago"
                        error={form.errors.method}
                    >
                        <NativeSelect
                            id="method"
                            value={form.data.method}
                            onChange={(event) =>
                                form.setData('method', event.target.value)
                            }
                            required
                        >
                            {methods.map((method) => (
                                <option key={method.value} value={method.value}>
                                    {method.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <TreasuryField
                        treasuries={treasuries}
                        method={form.data.method}
                        value={form.data.treasury_id}
                        onChange={(value) => form.setData('treasury_id', value)}
                        error={form.errors.treasury_id}
                    />
                </div>

                {unit_id !== null && (
                    <section className="space-y-3 rounded-lg border p-4 text-sm">
                        <h2 className="font-medium">
                            {open_charges.length === 0
                                ? 'La unidad no tiene cargos abiertos.'
                                : `Debe ${formatMoney(debt, currency)} en ${open_charges.length} ${open_charges.length === 1 ? 'cargo' : 'cargos'}.`}
                        </h2>
                        {credit > 0 && (
                            <p className="text-muted-foreground">
                                Ya tiene {formatMoney(credit, currency)} a
                                favor.
                            </p>
                        )}
                        {open_charges.length > 0 && (
                            <table className="w-full">
                                <thead className="text-left text-muted-foreground">
                                    <tr>
                                        <th className="py-1 font-medium">
                                            Cargo
                                        </th>
                                        <th className="py-1 font-medium">
                                            Vence
                                        </th>
                                        <th className="py-1 text-right font-medium">
                                            Saldo
                                        </th>
                                        <th className="py-1 text-right font-medium">
                                            Este abono cubre
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {(
                                        preview?.covered ??
                                        open_charges.map((charge) => ({
                                            charge,
                                            applied: 0,
                                        }))
                                    ).map(({ charge, applied }) => (
                                        <tr
                                            key={charge.id}
                                            className="border-t"
                                        >
                                            <td className="py-1">
                                                {charge.account} ·{' '}
                                                {charge.concept}
                                            </td>
                                            <td className="py-1">
                                                {formatDate(charge.due_date)}
                                            </td>
                                            <td className="py-1 text-right">
                                                {formatMoney(
                                                    charge.balance,
                                                    currency,
                                                )}
                                            </td>
                                            <td className="py-1 text-right">
                                                {applied > 0
                                                    ? formatMoney(
                                                          applied,
                                                          currency,
                                                      )
                                                    : '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                        {preview && preview.left > 0 && (
                            <p className="font-medium">
                                Quedan {formatMoney(preview.left, currency)} a
                                favor.
                            </p>
                        )}
                    </section>
                )}

                <div className="grid gap-6 sm:grid-cols-3">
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
                    <Field
                        id="paid_on"
                        label="Fecha de pago"
                        error={form.errors.paid_on}
                    >
                        <Input
                            id="paid_on"
                            type="date"
                            max={today}
                            value={form.data.paid_on}
                            onChange={(event) =>
                                form.setData('paid_on', event.target.value)
                            }
                            required
                        />
                    </Field>
                    <Field
                        id="reference"
                        label="Referencia"
                        hint="N.º de transacción o de boleta."
                        error={form.errors.reference}
                    >
                        <Input
                            id="reference"
                            value={form.data.reference}
                            onChange={(event) =>
                                form.setData('reference', event.target.value)
                            }
                            maxLength={100}
                        />
                    </Field>
                </div>

                <div className="grid gap-6 sm:grid-cols-2">
                    <Field
                        id="receipt"
                        label="Comprobante"
                        hint={`Foto o PDF, hasta ${Math.round(receipt_max_kb / 1024)} MB. Opcional.`}
                        error={form.errors.receipt}
                    >
                        <Input
                            id="receipt"
                            type="file"
                            accept="image/jpeg,image/png,image/webp,application/pdf"
                            onChange={(event) =>
                                form.setData(
                                    'receipt',
                                    event.target.files?.[0] ?? null,
                                )
                            }
                        />
                    </Field>
                    <Field id="notes" label="Notas" error={form.errors.notes}>
                        <Input
                            id="notes"
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                            maxLength={500}
                        />
                    </Field>
                </div>

                <Button type="submit" disabled={form.processing}>
                    Registrar abono
                </Button>
            </form>
        </>
    );
}

PaymentsCreate.layout = {
    breadcrumbs: [
        { title: 'Abonos', href: index() },
        { title: 'Registrar', href: create() },
    ],
};
