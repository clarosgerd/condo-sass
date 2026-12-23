import { Head, Link, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney, formatMonthYear } from '@/lib/format';
import { MONTHLY_REPORT_VARIANT } from '@/lib/monthly-reports';
import { index, show } from '@/routes/condominium/billing/monthly-reports';
import type { MonthlyReportStatus } from '@/types';

type Month = {
    period: string;
    status: MonthlyReportStatus | null;
    status_label: string;
    closing_balance: number | null;
};

export default function MonthlyReportsIndex({
    months,
    started,
    last_period,
    can,
}: {
    months: Month[];
    started: boolean;
    last_period: string;
    can: { manage: boolean };
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';

    return (
        <>
            <Head title="Rendiciones de cuentas" />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading
                    title="Rendiciones de cuentas"
                    description="Una por mes: la administración la arma y la cierra, y el directorio la aprueba. Al aprobarla se publica para los residentes, solo con totales."
                />

                {!started && can.manage && (
                    <div className="space-y-3 rounded-lg border p-4 text-sm">
                        <p>
                            Todavía no hay rendiciones. La primera lleva el
                            saldo con el que empieza el condominio; las
                            siguientes siguen mes a mes.
                        </p>
                        <label className="flex flex-wrap items-center gap-2">
                            <span className="text-muted-foreground">
                                Empezar por
                            </span>
                            <Input
                                type="month"
                                max={last_period}
                                defaultValue={last_period}
                                className="w-44"
                                onChange={(event) =>
                                    event.target.value &&
                                    router.get(show(event.target.value).url)
                                }
                                aria-label="Mes de la primera rendición"
                            />
                        </label>
                    </div>
                )}

                <ul className="divide-y rounded-lg border text-sm">
                    {months.map((month) => (
                        <li
                            key={month.period}
                            className="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                            data-month={month.period}
                        >
                            <Link
                                href={show(month.period)}
                                className="font-medium capitalize hover:underline"
                            >
                                {formatMonthYear(`${month.period}-01`)}
                            </Link>
                            <span className="flex items-center gap-3">
                                {month.closing_balance !== null && (
                                    <span className="whitespace-nowrap text-muted-foreground">
                                        Saldo final{' '}
                                        {formatMoney(
                                            month.closing_balance,
                                            currency,
                                        )}
                                    </span>
                                )}
                                <Badge
                                    variant={
                                        month.status
                                            ? MONTHLY_REPORT_VARIANT[
                                                  month.status
                                              ]
                                            : 'outline'
                                    }
                                >
                                    {month.status_label}
                                </Badge>
                                {!month.status && can.manage && (
                                    <Button size="sm" variant="outline" asChild>
                                        <Link href={show(month.period)}>
                                            Armar
                                        </Link>
                                    </Button>
                                )}
                            </span>
                        </li>
                    ))}
                </ul>
            </div>
        </>
    );
}

MonthlyReportsIndex.layout = {
    breadcrumbs: [{ title: 'Rendiciones', href: index() }],
};
