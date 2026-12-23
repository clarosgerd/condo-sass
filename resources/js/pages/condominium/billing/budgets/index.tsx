import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import type { BudgetStatus } from '@/lib/budgets';
import { BUDGET_VARIANT } from '@/lib/budgets';
import { index, show } from '@/routes/condominium/billing/budgets';

type Year = {
    year: number;
    approved_version: number | null;
    open_status: BudgetStatus | null;
    open_status_label: string | null;
};

export default function BudgetsIndex({
    years,
    can,
}: {
    years: Year[];
    can: { manage: boolean };
}) {
    return (
        <>
            <Head title="Presupuesto" />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading
                    title="Presupuesto"
                    description="Lo que se espera cobrar y gastar en el año, por cuenta y por mes. La administración lo carga y el directorio lo aprueba."
                />

                <ul className="divide-y rounded-lg border">
                    {years.map((year) => {
                        const empty =
                            year.approved_version === null &&
                            year.open_status === null;

                        return (
                            <li
                                key={year.year}
                                className="flex flex-wrap items-center justify-between gap-2 px-4 py-3"
                                data-year={year.year}
                            >
                                {empty && !can.manage ? (
                                    <span className="text-muted-foreground">
                                        {year.year}
                                    </span>
                                ) : (
                                    <Link
                                        href={show(year.year)}
                                        className="font-medium hover:underline"
                                    >
                                        {year.year}
                                    </Link>
                                )}
                                <div className="flex flex-wrap items-center gap-2 text-sm">
                                    {year.approved_version !== null && (
                                        <Badge variant="default">
                                            Aprobado
                                            {year.approved_version > 1 &&
                                                ` · versión ${year.approved_version}`}
                                        </Badge>
                                    )}
                                    {year.open_status !== null && (
                                        <Badge
                                            variant={
                                                BUDGET_VARIANT[year.open_status]
                                            }
                                        >
                                            {year.approved_version !== null
                                                ? `Reformulación: ${year.open_status_label?.toLowerCase()}`
                                                : year.open_status_label}
                                        </Badge>
                                    )}
                                    {empty && (
                                        <span className="text-muted-foreground">
                                            {can.manage
                                                ? 'Sin cargar'
                                                : 'Todavía no hay'}
                                        </span>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>
            </div>
        </>
    );
}

BudgetsIndex.layout = {
    breadcrumbs: [{ title: 'Presupuesto', href: index() }],
};
