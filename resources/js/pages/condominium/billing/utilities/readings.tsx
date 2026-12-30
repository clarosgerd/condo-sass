import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { ImportStat } from '@/components/import/import-upload';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney } from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import { index as accountsIndex } from '@/routes/condominium/billing/accounts';
import { show as batchShow } from '@/routes/condominium/billing/charges/batches';
import {
    bills,
    meters,
    readings,
} from '@/routes/condominium/billing/utilities';
import { store } from '@/routes/condominium/billing/utilities/readings';
import type {
    ServiceAccountOption,
    UtilityReadingRow,
} from '@/types/utilities';

/**
 * SP5 (doc 22): las lecturas del mes de una cuenta de servicio, a mano. Con lecturas se cobra
 * (actual − anterior) × el precio por unidad; también se puede poner el monto del aviso. Una
 * vivienda con el cargo del mes ya no se edita.
 */
export default function UtilityReadings({
    accounts,
    account_id,
    month,
    max_month,
    rows,
}: {
    accounts: ServiceAccountOption[];
    account_id: number | null;
    month: string;
    max_month: string;
    rows: UtilityReadingRow[];
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const result = usePage().flash.utilityReadingsResult;
    const account = accounts.find((item) => item.value === account_id);
    const unit = account?.unit ?? '';

    const form = useForm({
        account_id: account_id ?? 0,
        period: month,
        unit_price: '',
        readings: rows
            .filter((row) => !row.charged)
            .map((row) => ({
                unit_id: row.unit_id,
                previous: row.previous ?? '',
                current: row.current ?? '',
                amount: '',
            })),
    });

    const choose = (changes: { cuenta?: number; mes?: string }) => {
        router.get(
            readings().url,
            {
                cuenta: changes.cuenta ?? account_id ?? '',
                mes: changes.mes ?? month,
            },
            { preserveScroll: true, replace: true },
        );
    };

    const edit = (
        unitId: number,
        key: 'previous' | 'current' | 'amount',
        value: string,
    ) => {
        form.setData(
            'readings',
            form.data.readings.map((reading) =>
                reading.unit_id === unitId
                    ? { ...reading, [key]: value }
                    : reading,
            ),
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store().url, { preserveScroll: true });
    };

    const pending = new Map(
        form.data.readings.map((reading) => [reading.unit_id, reading]),
    );

    return (
        <>
            <Head title="Servicios" />

            <div className="max-w-5xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Servicios"
                        description="Luz, agua, gas u otro servicio por vivienda: cargá la lectura actual de cada medidor, o el monto del aviso. Genera el cargo del mes a cada vivienda."
                    />
                    <div className="flex gap-2">
                        <Button variant="outline" asChild>
                            <Link href={bills()}>Facturas</Link>
                        </Button>
                        {account_id !== null && (
                            <Button variant="outline" asChild>
                                <Link
                                    href={meters({
                                        query: { cuenta: account_id },
                                    })}
                                >
                                    Medidores
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {accounts.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Todavía no hay cuentas de servicio. En{' '}
                        <Link
                            href={accountsIndex()}
                            className="underline underline-offset-4"
                        >
                            Cuentas
                        </Link>
                        , creá una (por ejemplo LUZ) y elegí su servicio.
                    </p>
                ) : (
                    <div className="grid gap-6 sm:grid-cols-2">
                        <Field id="account" label="Cuenta">
                            <NativeSelect
                                id="account"
                                value={account_id ?? ''}
                                onChange={(event) =>
                                    choose({
                                        cuenta: Number(event.target.value),
                                    })
                                }
                            >
                                {accounts.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                        {item.service_label
                                            ? ` (${item.service_label})`
                                            : ''}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field
                            id="period"
                            label="Mes"
                            hint="Hasta el mes que viene."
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
                )}

                {account_id !== null && rows.length > 0 && (
                    <form onSubmit={submit} className="space-y-4">
                        <div className="w-56">
                            <Field
                                id="unit_price"
                                label={`Precio por ${unit || 'unidad'}`}
                                hint="En Bs; solo para las filas con lecturas."
                                error={
                                    form.errors.unit_price ??
                                    form.errors.account_id ??
                                    form.errors.period
                                }
                            >
                                <Input
                                    id="unit_price"
                                    inputMode="decimal"
                                    placeholder="0.00"
                                    value={form.data.unit_price}
                                    onChange={(event) =>
                                        form.setData(
                                            'unit_price',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </div>

                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-3 py-2">Unidad</th>
                                        <th className="px-3 py-2">Medidor</th>
                                        <th className="px-3 py-2">
                                            Anterior {unit && `(${unit})`}
                                        </th>
                                        <th className="px-3 py-2">
                                            Actual {unit && `(${unit})`}
                                        </th>
                                        <th className="px-3 py-2">
                                            o monto (Bs)
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {rows.map((row) => {
                                        const reading = pending.get(
                                            row.unit_id,
                                        );

                                        return (
                                            <tr key={row.unit_id}>
                                                <td className="px-3 py-2 font-medium">
                                                    {row.code}
                                                </td>
                                                <td className="px-3 py-2 text-muted-foreground">
                                                    {row.supply_number
                                                        ? `${row.provider ? `${row.provider} ` : ''}${row.supply_number}`
                                                        : '—'}
                                                </td>
                                                {reading === undefined ? (
                                                    <>
                                                        <td className="px-3 py-2">
                                                            {row.previous ??
                                                                '—'}
                                                        </td>
                                                        <td className="px-3 py-2">
                                                            {row.current ?? '—'}
                                                        </td>
                                                        <td className="px-3 py-2">
                                                            {row.amount !==
                                                                null &&
                                                                formatMoney(
                                                                    row.amount,
                                                                    currency,
                                                                )}{' '}
                                                            <span className="text-muted-foreground">
                                                                ya cargado
                                                            </span>
                                                        </td>
                                                    </>
                                                ) : (
                                                    <>
                                                        {(
                                                            [
                                                                'previous',
                                                                'current',
                                                                'amount',
                                                            ] as const
                                                        ).map((key) => (
                                                            <td
                                                                key={key}
                                                                className="px-3 py-1"
                                                            >
                                                                <Input
                                                                    aria-label={`${row.code}: ${key === 'previous' ? 'lectura anterior' : key === 'current' ? 'lectura actual' : 'monto'}`}
                                                                    inputMode="decimal"
                                                                    className="h-8 w-28"
                                                                    value={
                                                                        reading[
                                                                            key
                                                                        ]
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        edit(
                                                                            row.unit_id,
                                                                            key,
                                                                            event
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                />
                                                            </td>
                                                        ))}
                                                    </>
                                                )}
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>

                        <Button disabled={form.processing}>
                            Cargar {monthLabel(month)}
                        </Button>
                    </form>
                )}

                {result && (
                    <section className="space-y-4 rounded-lg border p-4">
                        <h2 className="font-medium">Resultado</h2>
                        <dl className="grid grid-cols-3 gap-3 text-sm">
                            <ImportStat
                                label="Cargos creados"
                                value={result.charges}
                            />
                            <ImportStat
                                label="Sin consumo"
                                value={result.without_consumption}
                            />
                            <ImportStat
                                label="Con errores"
                                value={result.rows_failed}
                            />
                        </dl>
                        {result.charges > 0 && (
                            <p className="text-sm">
                                Se cargaron{' '}
                                {formatMoney(result.total, currency)}.
                                {result.batch_id && (
                                    <Button
                                        variant="link"
                                        asChild
                                        className="h-auto px-2"
                                    >
                                        <Link href={batchShow(result.batch_id)}>
                                            Ver los cargos
                                        </Link>
                                    </Button>
                                )}
                            </p>
                        )}
                        {result.errors.length > 0 && (
                            <ul className="space-y-1 text-sm text-destructive">
                                {result.errors.map((error, index) => (
                                    <li key={index}>
                                        <span className="font-medium">
                                            {error.code ?? '—'}:
                                        </span>{' '}
                                        {error.messages.join(' ')}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}
            </div>
        </>
    );
}

UtilityReadings.layout = {
    breadcrumbs: [{ title: 'Servicios', href: readings() }],
};
