import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney } from '@/lib/format';
import { index } from '@/routes/condominium/billing/my-payments';
import { store } from '@/routes/condominium/billing/my-payments/pay';
import type { PayableCharge } from '@/types';

/** W1 (PAY-02): elegir hasta qué cargo pagar por QR. Se cubren siempre los más antiguos primero. */
export default function PayWithQr({
    unit,
    charges,
}: {
    unit: { id: number; code: string };
    charges: PayableCharge[];
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const [count, setCount] = useState(charges.length);
    const form = useForm({});
    const errors = form.errors as Record<string, string | undefined>;
    const last = charges[count - 1];

    const submit = () => {
        form.transform(() => ({ last_charge_id: last.id }));
        form.post(store(unit.id).url, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Pagar con QR" />

            <div className="max-w-2xl space-y-6 p-4">
                <Heading
                    title={`Pagar ${unit.code} con QR`}
                    description="Elegí qué pagar. Primero se cubre lo más antiguo: si marcás un cargo, entran también los anteriores."
                />

                {charges.length === 0 ? (
                    <div className="space-y-4 text-sm">
                        <p>Esta unidad no tiene nada pendiente.</p>
                        <Button asChild variant="outline">
                            <Link href={index()}>Volver a Mis pagos</Link>
                        </Button>
                    </div>
                ) : (
                    <>
                        <ul className="divide-y rounded-lg border text-sm">
                            {charges.map((charge, position) => (
                                <li key={charge.id}>
                                    <label className="flex cursor-pointer items-center gap-3 p-4">
                                        <Checkbox
                                            checked={position < count}
                                            onCheckedChange={(checked) =>
                                                setCount(
                                                    checked
                                                        ? position + 1
                                                        : position,
                                                )
                                            }
                                        />
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-medium break-words">
                                                {charge.concept}
                                            </span>
                                            <span className="text-muted-foreground">
                                                Vence el{' '}
                                                {formatDate(charge.due_date)}
                                            </span>
                                        </span>
                                        <span className="font-medium tabular-nums">
                                            {formatMoney(
                                                charge.balance,
                                                currency,
                                            )}
                                        </span>
                                    </label>
                                </li>
                            ))}
                        </ul>

                        <div className="flex items-baseline justify-between text-sm">
                            <span>Total a pagar</span>
                            <span
                                data-total
                                className="text-xl font-semibold tabular-nums"
                            >
                                {formatMoney(last?.total ?? 0, currency)}
                            </span>
                        </div>
                        <InputError message={errors.last_charge_id} />

                        <div className="flex flex-wrap gap-3">
                            <Button
                                onClick={submit}
                                disabled={count === 0 || form.processing}
                            >
                                Generar QR
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={index()}>Volver</Link>
                            </Button>
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

PayWithQr.layout = {
    breadcrumbs: [
        { title: 'Mis pagos', href: index() },
        { title: 'Pagar con QR', href: '#' },
    ],
};
