import { Head, Link, router, useForm } from '@inertiajs/react';
import { useMemo } from 'react';
import type { FormEvent, ReactNode } from 'react';
import AccountRateController from '@/actions/App/Modules/Billing/Http/Controllers/AccountRateController';
import InputError from '@/components/input-error';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney, formatNumber } from '@/lib/format';
import type { RateMethod } from '@/lib/rates';
import { amountFor, monthLabel, toInput, toMinor } from '@/lib/rates';
import { destroy, index, show } from '@/routes/condominium/billing/rates';
import type { AccountRate, Option, RateUnitRow } from '@/types';

type Props = {
    account: { id: number; code: string; name: string; is_active: boolean };
    month: string;
    current_month: string;
    rate: AccountRate | null;
    versions: { id: number; effective_from: string; method_label: string }[];
    units: RateUnitRow[];
    totals: {
        units: number;
        amount: number;
        without_amount: number;
        aliquot: string;
    };
    methods: Option[];
    unit_types: Option[];
    can: { manage: boolean };
};

export default function RatesShow(props: Props) {
    const { account, month, rate, versions, can } = props;

    return (
        <>
            <Head title={`Tarifa ${account.code}`} />

            <div className="space-y-6 p-4">
                <Heading
                    title={`Tarifa · ${account.code} ${account.name}`}
                    description={
                        rate
                            ? `Vigente en ${monthLabel(month)}: ${rate.method_label}, desde ${monthLabel(rate.effective_from)}.`
                            : `Sin tarifa en ${monthLabel(month)}.`
                    }
                />

                {versions.length > 0 && (
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="text-muted-foreground">
                            Versiones:
                        </span>
                        {versions.map((version) => (
                            <Link
                                key={version.id}
                                href={show(account.id, {
                                    query: { mes: version.effective_from },
                                })}
                                preserveScroll
                            >
                                <Badge
                                    variant={
                                        rate?.id === version.id
                                            ? 'default'
                                            : 'outline'
                                    }
                                >
                                    desde {monthLabel(version.effective_from)} ·{' '}
                                    {version.method_label}
                                </Badge>
                            </Link>
                        ))}
                    </div>
                )}

                {!account.is_active && (
                    <Alert>
                        <AlertDescription>
                            La cuenta está inactiva: no se le cargan tarifas
                            nuevas.
                        </AlertDescription>
                    </Alert>
                )}

                {can.manage ? (
                    <RateForm {...props} />
                ) : (
                    <UnitsTable rows={props.units} totals={props.totals} />
                )}

                {can.manage && rate && (
                    <section className="space-y-3 rounded-lg border p-4">
                        <Heading
                            variant="small"
                            title={`Quitar la versión desde ${monthLabel(rate.effective_from)}`}
                            description="Vuelve a valer la versión anterior, si hay una."
                        />
                        <Button
                            variant="destructive"
                            onClick={() => {
                                if (
                                    confirm(
                                        `¿Quitar la tarifa desde ${monthLabel(rate.effective_from)}?`,
                                    )
                                ) {
                                    router.delete(
                                        destroy({
                                            account: account.id,
                                            rate: rate.id,
                                        }).url,
                                    );
                                }
                            }}
                        >
                            Quitar versión
                        </Button>
                    </section>
                )}
            </div>
        </>
    );
}

function RateForm({
    account,
    month,
    rate,
    units,
    totals: savedTotals,
    methods,
    unit_types,
}: Props) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';

    const form = useForm<{
        effective_from: string;
        method: RateMethod;
        amount: string;
        amounts_by_type: Record<string, string>;
        overrides: Record<number, string>;
    }>({
        effective_from: rate?.effective_from ?? month,
        method: rate?.method ?? 'fixed',
        amount: rate?.amount_input ?? '',
        amounts_by_type: rate?.amounts_by_type_input ?? {},
        overrides: Object.fromEntries(
            units
                .filter((unit) => unit.override !== null)
                .map((unit) => [unit.id, toInput(unit.override ?? 0)]),
        ),
    });
    const { data, setData, errors, processing } = form;
    const fieldErrors = errors as Record<string, string | undefined>;

    const preview = useMemo(() => {
        const minorByType = Object.fromEntries(
            unit_types.map((type) => [
                type.value,
                toMinor(data.amounts_by_type[type.value] ?? ''),
            ]),
        );

        return units.map((unit) => {
            const calculated = amountFor(
                data.method,
                toMinor(data.amount),
                minorByType,
                unit,
            );
            const typed = data.overrides[unit.id]?.trim() ?? '';
            const override = typed === '' ? null : toMinor(typed);

            return {
                ...unit,
                calculated,
                override,
                amount: override ?? calculated,
            };
        });
    }, [units, unit_types, data]);

    const totals = {
        units: preview.length,
        amount: preview.reduce((sum, row) => sum + (row.amount ?? 0), 0),
        without_amount: preview.filter((row) => row.amount === null).length,
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(AccountRateController.update(account.id), {
            preserveScroll: true,
        });
    };

    return (
        <form onSubmit={submit} className="space-y-6">
            <div className="grid max-w-3xl gap-6 sm:grid-cols-3">
                <Field
                    id="effective_from"
                    label="Vigente desde"
                    hint="Si ya hay una versión en ese mes, se reemplaza."
                    error={errors.effective_from}
                >
                    <Input
                        id="effective_from"
                        type="month"
                        value={data.effective_from}
                        onChange={(event) =>
                            setData('effective_from', event.target.value)
                        }
                        required
                    />
                </Field>
                <Field
                    id="method"
                    label="Forma de cálculo"
                    error={errors.method}
                >
                    <NativeSelect
                        id="method"
                        value={data.method}
                        onChange={(event) =>
                            setData('method', event.target.value as RateMethod)
                        }
                    >
                        {methods.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>

                {data.method === 'by_type' ? (
                    unit_types.map((type) => (
                        <Field
                            key={type.value}
                            id={`amount_${type.value}`}
                            label={`Monto por ${type.label.toLowerCase()}`}
                            error={fieldErrors[`amounts_by_type.${type.value}`]}
                        >
                            <Input
                                id={`amount_${type.value}`}
                                inputMode="decimal"
                                value={data.amounts_by_type[type.value] ?? ''}
                                onChange={(event) =>
                                    setData('amounts_by_type', {
                                        ...data.amounts_by_type,
                                        [type.value]: event.target.value,
                                    })
                                }
                                required
                            />
                        </Field>
                    ))
                ) : (
                    <Field
                        id="amount"
                        label={
                            data.method === 'fixed'
                                ? 'Monto por unidad'
                                : 'Total a repartir'
                        }
                        hint={
                            data.method === 'aliquot'
                                ? `Suma de alícuotas: ${formatNumber(savedTotals.aliquot, 5)} %.`
                                : undefined
                        }
                        error={errors.amount}
                    >
                        <Input
                            id="amount"
                            inputMode="decimal"
                            value={data.amount}
                            onChange={(event) =>
                                setData('amount', event.target.value)
                            }
                            required
                        />
                    </Field>
                )}
            </div>

            <InputError message={fieldErrors.overrides} />

            <UnitsTable
                rows={preview}
                totals={totals}
                currency={currency}
                overrideInput={(row) => (
                    <Input
                        inputMode="decimal"
                        aria-label={`Ajuste para ${row.code}`}
                        placeholder="—"
                        value={data.overrides[row.id] ?? ''}
                        onChange={(event) =>
                            setData('overrides', {
                                ...data.overrides,
                                [row.id]: event.target.value,
                            })
                        }
                        className="h-8 w-32 text-right"
                    />
                )}
                overrideError={(row) => fieldErrors[`overrides.${row.id}`]}
            />

            <Button disabled={processing}>Guardar tarifa</Button>
        </form>
    );
}

function UnitsTable({
    rows,
    totals,
    currency = 'BOB',
    overrideInput,
    overrideError,
}: {
    rows: RateUnitRow[];
    totals: { units: number; amount: number; without_amount: number };
    currency?: string;
    overrideInput?: (row: RateUnitRow) => ReactNode;
    overrideError?: (row: RateUnitRow) => string | undefined;
}) {
    const { tenant } = useTenant();
    const money = (minor: number | null) =>
        formatMoney(minor, tenant?.currency ?? currency);

    return (
        <div className="space-y-2">
            <p className="text-sm">
                {totals.units} unidades · total {money(totals.amount)}
                {totals.without_amount > 0 && (
                    <span className="text-destructive">
                        {' '}
                        · {totals.without_amount} sin monto (no van a recibir
                        cargo)
                    </span>
                )}
            </p>
            <div className="overflow-x-auto rounded-lg border">
                <table className="w-full text-sm">
                    <thead className="bg-muted/50 text-left">
                        <tr>
                            <th className="px-4 py-2 font-medium">Unidad</th>
                            <th className="px-4 py-2 font-medium">Tipo</th>
                            <th className="px-4 py-2 text-right font-medium">
                                Alícuota
                            </th>
                            <th className="px-4 py-2 text-right font-medium">
                                Calculado
                            </th>
                            {overrideInput && (
                                <th className="px-4 py-2 text-right font-medium">
                                    Ajuste
                                </th>
                            )}
                            <th className="px-4 py-2 text-right font-medium">
                                Paga
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {rows.map((row) => (
                            <tr key={row.id}>
                                <td className="px-4 py-2 font-medium">
                                    {row.code}
                                </td>
                                <td className="px-4 py-2">{row.type_label}</td>
                                <td className="px-4 py-2 text-right">
                                    {row.aliquot === null
                                        ? '—'
                                        : formatNumber(row.aliquot, 5)}
                                </td>
                                <td className="px-4 py-2 text-right">
                                    {money(row.calculated)}
                                </td>
                                {overrideInput && (
                                    <td className="px-4 py-2">
                                        <div className="flex flex-col items-end">
                                            {overrideInput(row)}
                                            <InputError
                                                message={overrideError?.(row)}
                                            />
                                        </div>
                                    </td>
                                )}
                                <td
                                    className={`px-4 py-2 text-right ${row.amount === null ? 'text-destructive' : 'font-medium'}`}
                                >
                                    {money(row.amount)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

RatesShow.layout = (props: Props) => ({
    breadcrumbs: [
        { title: 'Tarifas', href: index() },
        { title: props.account.code, href: show(props.account.id) },
    ],
});
