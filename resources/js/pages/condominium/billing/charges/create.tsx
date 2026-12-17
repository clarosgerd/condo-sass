import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney, formatNumber } from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import { create, store, summary } from '@/routes/condominium/billing/charges';
import type { ChargePlanStatus, ChargePreview } from '@/types';

type Props = {
    accounts: { value: number; label: string }[];
    account_id: number | null;
    month: string;
    max_month: string;
    preview: ChargePreview | null;
};

const statusBadge: Record<
    ChargePlanStatus,
    {
        label: string;
        variant: 'default' | 'secondary' | 'outline' | 'destructive';
    }
> = {
    new: { label: 'Se genera', variant: 'default' },
    existing: { label: 'Ya generado', variant: 'secondary' },
    exempt: { label: 'Exenta', variant: 'outline' },
    no_amount: { label: 'Sin monto', variant: 'destructive' },
};

export default function ChargesCreate({
    accounts,
    account_id,
    month,
    max_month,
    preview,
}: Props) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [processing, setProcessing] = useState(false);

    // Cambiar la cuenta o el mes recalcula la vista previa en el servidor; no crea nada.
    const choose = (changes: { cuenta?: number | null; mes?: string }) => {
        const query: Record<string, string | number> = {};
        const cuenta = 'cuenta' in changes ? changes.cuenta : account_id;
        const mes = changes.mes ?? month;

        if (cuenta) {
            query.cuenta = cuenta;
        }

        if (mes) {
            query.mes = mes;
        }

        router.get(create().url, query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const generate = () => {
        if (!preview || account_id === null) {
            return;
        }

        const { new: count, new_total } = preview.totals;

        if (
            !confirm(
                `¿Generar ${count} ${count === 1 ? 'cargo' : 'cargos'} por ${formatMoney(new_total, currency)}?`,
            )
        ) {
            return;
        }

        router.post(
            store().url,
            { account_id, period: month },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <>
            <Head title="Generar cargos" />

            <div className="space-y-6 p-4">
                <Heading
                    title="Generar cargos"
                    description="Elegí la cuenta y el mes: antes de confirmar ves qué se crea para cada unidad, con la tarifa vigente."
                />

                <div className="grid gap-6 sm:grid-cols-3">
                    <Field
                        id="account"
                        label="Cuenta"
                        error={errors.account_id}
                    >
                        <NativeSelect
                            id="account"
                            value={account_id ?? ''}
                            onChange={(event) =>
                                choose({
                                    cuenta: event.target.value
                                        ? Number(event.target.value)
                                        : null,
                                })
                            }
                        >
                            <option value="">Elegí una cuenta</option>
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
                    <Field
                        id="period"
                        label="Mes"
                        hint="Hasta el mes que viene."
                        error={errors.period}
                    >
                        <Input
                            id="period"
                            type="month"
                            value={month}
                            max={max_month}
                            onChange={(event) =>
                                event.target.value &&
                                choose({ mes: event.target.value })
                            }
                        />
                    </Field>
                </div>

                {preview === null ? (
                    <p className="text-sm text-muted-foreground">
                        Elegí una cuenta para ver la vista previa.
                    </p>
                ) : preview.rate === null ? (
                    <Alert>
                        <AlertDescription>
                            La cuenta no tiene tarifa en {monthLabel(month)}.
                            Cargala en Tarifas antes de generar.
                        </AlertDescription>
                    </Alert>
                ) : (
                    <Preview
                        preview={preview}
                        currency={currency}
                        processing={processing}
                        onGenerate={generate}
                    />
                )}
            </div>
        </>
    );
}

function Preview({
    preview,
    currency,
    processing,
    onGenerate,
}: {
    preview: ChargePreview;
    currency: string;
    processing: boolean;
    onGenerate: () => void;
}) {
    const { totals } = preview;

    return (
        <section className="space-y-4">
            <div className="space-y-1 text-sm">
                <p>
                    <span className="font-medium">{preview.concept}</span> ·
                    tarifa {preview.rate?.method_label.toLowerCase()} desde{' '}
                    {monthLabel(preview.rate?.effective_from ?? '')} · vence el{' '}
                    {formatDate(preview.due_date)}
                </p>
                <p>
                    Se generan{' '}
                    <span className="font-medium">
                        {formatNumber(totals.new)}{' '}
                        {totals.new === 1 ? 'cargo' : 'cargos'}
                    </span>{' '}
                    por{' '}
                    <span className="font-medium">
                        {formatMoney(totals.new_total, currency)}
                    </span>
                    .
                </p>
                {(totals.existing > 0 ||
                    totals.exempt > 0 ||
                    totals.no_amount > 0) && (
                    <p className="text-muted-foreground">
                        {[
                            totals.existing > 0 &&
                                `${totals.existing} ya tienen el cargo del mes`,
                            totals.exempt > 0 &&
                                `${totals.exempt} exentas (monto 0)`,
                            totals.no_amount > 0 &&
                                `${totals.no_amount} sin monto en la tarifa`,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                        : no se les genera.
                    </p>
                )}
            </div>

            <div className="overflow-x-auto rounded-lg border">
                <table className="w-full text-sm">
                    <thead className="bg-muted/50 text-left">
                        <tr>
                            <th className="px-4 py-2 font-medium">Unidad</th>
                            <th className="px-4 py-2 font-medium">Tipo</th>
                            <th className="px-4 py-2 text-right font-medium">
                                Monto
                            </th>
                            <th className="px-4 py-2 font-medium">Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        {preview.rows.map((row) => (
                            <tr key={row.id} className="border-t">
                                <td className="px-4 py-2 font-medium">
                                    {row.code}
                                </td>
                                <td className="px-4 py-2">{row.type_label}</td>
                                <td className="px-4 py-2 text-right">
                                    {formatMoney(row.amount, currency)}
                                    {row.override && (
                                        <span className="ml-1 text-xs text-muted-foreground">
                                            (ajuste)
                                        </span>
                                    )}
                                </td>
                                <td className="px-4 py-2">
                                    <Badge
                                        variant={
                                            statusBadge[row.status].variant
                                        }
                                    >
                                        {statusBadge[row.status].label}
                                    </Badge>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <Button
                onClick={onGenerate}
                disabled={processing || totals.new === 0}
            >
                {totals.new === 0
                    ? 'No hay cargos nuevos'
                    : `Generar ${formatNumber(totals.new)} ${totals.new === 1 ? 'cargo' : 'cargos'}`}
            </Button>
        </section>
    );
}

ChargesCreate.layout = {
    breadcrumbs: [
        { title: 'Cargos', href: summary() },
        { title: 'Generar', href: create() },
    ],
};
