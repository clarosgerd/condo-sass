import { Head, Link, router, useForm } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatMoney, formatMonthYear } from '@/lib/format';
import { toInput } from '@/lib/rates';
import { index as expenses, show } from '@/routes/condominium/billing/expenses';
import {
    confirm,
    index,
    load,
} from '@/routes/condominium/billing/fixed-expenses';
import type { FixedExpenseProposal } from '@/types';

type Item = {
    template_id: number;
    include: boolean;
    amount: string;
    spent_on: string;
};

function shift(period: string, months: number): string {
    const [year, month] = period.split('-').map(Number);
    const date = new Date(year, month - 1 + months, 1);

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
}

export default function FixedExpensesLoad({
    period,
    current_period,
    today,
    proposals,
}: {
    period: string;
    current_period: string;
    today: string;
    proposals: FixedExpenseProposal[];
}) {
    const open = proposals.filter((proposal) => proposal.expense === null);
    const loaded = proposals.filter((proposal) => proposal.expense !== null);
    const month = formatMonthYear(`${period}-01`);

    const form = useForm<{ period: string; items: Item[] }>({
        period,
        items: open.map((proposal) => ({
            template_id: proposal.template_id,
            include: true,
            amount: toInput(proposal.amount),
            spent_on: proposal.spent_on,
        })),
    });

    const chosen = form.data.items.filter((item) => item.include);
    // Los errores vienen por posición en la lista enviada (solo las marcadas).
    const errorFor = (templateId: number, field: string) => {
        const position = chosen.findIndex(
            (item) => item.template_id === templateId,
        );

        return position === -1
            ? undefined
            : (form.errors as Record<string, string | undefined>)[
                  `items.${position}.${field}`
              ];
    };

    const update = (index: number, changes: Partial<Item>) =>
        form.setData(
            'items',
            form.data.items.map((item, i) =>
                i === index ? { ...item, ...changes } : item,
            ),
        );

    const go = (next: string) =>
        router.get(load({ query: { period: next } }).url);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            period: data.period,
            items: data.items
                .filter((item) => item.include)
                .map(({ template_id, amount, spent_on }) => ({
                    template_id,
                    amount,
                    spent_on,
                })),
        }));
        form.post(confirm().url, { preserveScroll: true });
    };

    return (
        <>
            <Head title={`Gastos fijos de ${month}`} />

            <div className="max-w-4xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={`Gastos fijos de ${month}`}
                        description="Revisá el monto y la fecha de cada uno, desmarcá los que no corresponden y confirmá: se registran como egresos."
                    />
                    <div className="flex items-center gap-1">
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => go(shift(period, -1))}
                            aria-label="Mes anterior"
                        >
                            <ChevronLeft />
                        </Button>
                        <Input
                            type="month"
                            value={period}
                            max={current_period}
                            onChange={(event) =>
                                event.target.value && go(event.target.value)
                            }
                            className="w-40"
                            aria-label="Mes"
                        />
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => go(shift(period, 1))}
                            disabled={period >= current_period}
                            aria-label="Mes siguiente"
                        >
                            <ChevronRight />
                        </Button>
                    </div>
                </div>

                {proposals.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        No hay gastos fijos activos.{' '}
                        <Link href={index()} className="underline">
                            Cargalos en Gastos fijos
                        </Link>
                        .
                    </p>
                )}

                {open.length > 0 && (
                    <form onSubmit={submit} className="space-y-4">
                        <ul className="divide-y rounded-lg border">
                            {open.map((proposal, i) => {
                                const item = form.data.items[i];

                                return (
                                    <li
                                        key={proposal.template_id}
                                        className="grid gap-3 p-4 sm:grid-cols-[1fr_9rem_10rem] sm:items-start"
                                        data-proposal={proposal.description}
                                    >
                                        <label className="flex items-start gap-3">
                                            <input
                                                type="checkbox"
                                                className="mt-1"
                                                checked={item.include}
                                                onChange={(event) =>
                                                    update(i, {
                                                        include:
                                                            event.target
                                                                .checked,
                                                    })
                                                }
                                            />
                                            <span>
                                                <span className="font-medium">
                                                    {proposal.description}
                                                </span>
                                                <span className="block text-sm text-muted-foreground">
                                                    {[
                                                        proposal.account,
                                                        proposal.supplier,
                                                        proposal.method_label,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </span>
                                                <InputError
                                                    message={errorFor(
                                                        proposal.template_id,
                                                        'template_id',
                                                    )}
                                                />
                                            </span>
                                        </label>
                                        <div>
                                            <Input
                                                value={item.amount}
                                                onChange={(event) =>
                                                    update(i, {
                                                        amount: event.target
                                                            .value,
                                                    })
                                                }
                                                inputMode="decimal"
                                                disabled={!item.include}
                                                aria-label={`Monto de ${proposal.description}`}
                                            />
                                            <InputError
                                                message={errorFor(
                                                    proposal.template_id,
                                                    'amount',
                                                )}
                                            />
                                        </div>
                                        <div>
                                            <Input
                                                type="date"
                                                value={item.spent_on}
                                                max={today}
                                                onChange={(event) =>
                                                    update(i, {
                                                        spent_on:
                                                            event.target.value,
                                                    })
                                                }
                                                disabled={!item.include}
                                                aria-label={`Fecha de ${proposal.description}`}
                                            />
                                            <InputError
                                                message={errorFor(
                                                    proposal.template_id,
                                                    'spent_on',
                                                )}
                                            />
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>

                        <InputError
                            message={form.errors.items ?? form.errors.period}
                        />

                        <Button
                            type="submit"
                            disabled={form.processing || chosen.length === 0}
                        >
                            {chosen.length === 1
                                ? 'Cargar 1 egreso'
                                : `Cargar ${chosen.length} egresos`}
                        </Button>
                    </form>
                )}

                {proposals.length > 0 && open.length === 0 && (
                    <p
                        className="text-sm text-muted-foreground"
                        data-all-loaded
                    >
                        Todos los gastos fijos de {month} ya están cargados.
                    </p>
                )}

                {loaded.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-medium">Ya cargados</h2>
                        <ul className="divide-y rounded-lg border text-sm">
                            {loaded.map((proposal) => (
                                <li
                                    key={proposal.template_id}
                                    className="flex flex-wrap items-center justify-between gap-2 px-4 py-3"
                                    data-loaded={proposal.description}
                                >
                                    <span>{proposal.description}</span>
                                    <span className="flex items-center gap-3">
                                        <span className="whitespace-nowrap">
                                            {formatMoney(
                                                proposal.expense?.amount,
                                            )}
                                        </span>
                                        {proposal.expense && (
                                            <Link
                                                href={show(proposal.expense.id)}
                                                className="underline"
                                            >
                                                {proposal.expense.number}
                                            </Link>
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <p className="text-xs text-muted-foreground">
                            Si uno se cargó mal, anulalo desde el egreso y
                            vuelve a aparecer acá para cargarlo de nuevo.
                        </p>
                    </section>
                )}
            </div>
        </>
    );
}

FixedExpensesLoad.layout = (props: { period: string }) => ({
    breadcrumbs: [
        { title: 'Egresos', href: expenses() },
        { title: 'Gastos fijos', href: index() },
        {
            title: `Cargar ${formatMonthYear(`${props.period}-01`)}`,
            href: load({ query: { period: props.period } }),
        },
    ],
});
