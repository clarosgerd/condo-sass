import { Deferred, Head, Link, router, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import { InstallApp } from '@/components/install-app';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/format';
import { navIcon } from '@/lib/nav-icons';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { switchMethod } from '@/routes/condominium';
import { dashboard as platformDashboard } from '@/routes/platform';
import type { CondominiumSummary, Indicator, IndicatorGroup } from '@/types';

const TONE: Record<Indicator['tone'], string> = {
    neutral: '',
    good: 'text-emerald-700 dark:text-emerald-400',
    warning: 'text-amber-700 dark:text-amber-400',
    danger: 'text-destructive',
};

function value(indicator: Indicator, currency: string): string {
    if (indicator.value === null) {
        return '—';
    }

    if (indicator.format === 'money') {
        return formatMoney(indicator.value, currency);
    }

    return indicator.format === 'percent'
        ? `${indicator.value} %`
        : String(indicator.value);
}

/** RE1: una tarjeta del panel; si tiene listado, lleva a él. */
function IndicatorCard({
    indicator,
    currency,
}: {
    indicator: Indicator;
    currency: string;
}) {
    const body = (
        <>
            <span className="text-sm text-muted-foreground">
                {indicator.label}
            </span>
            <span
                className={cn(
                    'text-2xl font-semibold tabular-nums',
                    TONE[indicator.tone],
                )}
            >
                {value(indicator, currency)}
            </span>
            {indicator.hint && (
                <span className="text-xs text-muted-foreground">
                    {indicator.hint}
                </span>
            )}
        </>
    );
    const className = 'flex flex-col gap-1 rounded-xl border p-4';

    return indicator.href ? (
        <Link
            href={indicator.href}
            data-indicator={indicator.key}
            className={cn(className, 'transition-colors hover:bg-accent')}
        >
            {body}
        </Link>
    ) : (
        <div data-indicator={indicator.key} className={className}>
            {body}
        </div>
    );
}

/** RE1 (REP-02): una fila por condominio, para quien trabaja en varios. */
function EnterButton({ row }: { row: CondominiumSummary }) {
    if (row.active) {
        return <span className="text-xs text-muted-foreground">Estás acá</span>;
    }

    return (
        <Button
            size="sm"
            variant="outline"
            onClick={() => router.post(switchMethod(row.id).url)}
            aria-label={`Entrar a ${row.name}`}
        >
            Entrar
        </Button>
    );
}

function Summary({ rows }: { rows: CondominiumSummary[] }) {
    if (rows.length === 0) {
        return null;
    }

    return (
        <section className="space-y-3" data-summary>
            <h2 className="text-sm font-medium text-muted-foreground">
                Tus condominios
            </h2>
            {/* En el celular, una tarjeta por condominio: la tabla no entra. */}
            <ul className="space-y-2 md:hidden">
                {rows.map((row) => (
                    <li
                        key={row.id}
                        className="rounded-xl border p-4"
                        data-summary-card={row.name}
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <div className="font-medium">{row.name}</div>
                                <div className="text-xs text-muted-foreground">
                                    {row.organization}
                                </div>
                            </div>
                            <EnterButton row={row} />
                        </div>
                        <dl className="mt-3 grid grid-cols-3 gap-2 text-xs">
                            <div>
                                <dt className="text-muted-foreground">
                                    Cobranza
                                </dt>
                                <dd className="text-sm tabular-nums">
                                    {row.collection_rate === null
                                        ? '—'
                                        : `${row.collection_rate} %`}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    Deuda vencida
                                </dt>
                                <dd className="text-sm tabular-nums">
                                    {formatMoney(
                                        row.overdue_amount,
                                        row.currency,
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    Pendientes
                                </dt>
                                <dd className="text-sm tabular-nums">
                                    {row.pending ?? '—'}
                                </dd>
                            </div>
                        </dl>
                    </li>
                ))}
            </ul>
            <div className="hidden overflow-x-auto rounded-xl border md:block">
                <table className="w-full text-sm">
                    <thead className="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th className="px-4 py-2 font-medium">
                                Condominio
                            </th>
                            <th className="px-4 py-2 text-right font-medium">
                                Cobranza del mes
                            </th>
                            <th className="px-4 py-2 text-right font-medium">
                                Deuda vencida
                            </th>
                            <th className="px-4 py-2 text-right font-medium">
                                Pendientes
                            </th>
                            <th className="px-4 py-2" />
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr
                                key={row.id}
                                className="border-t"
                                data-summary-row={row.name}
                            >
                                <td className="px-4 py-2">
                                    <div className="font-medium">
                                        {row.name}
                                    </div>
                                    <div className="text-xs text-muted-foreground">
                                        {row.organization}
                                    </div>
                                </td>
                                <td className="px-4 py-2 text-right tabular-nums">
                                    {row.collection_rate === null
                                        ? '—'
                                        : `${row.collection_rate} %`}
                                </td>
                                <td className="px-4 py-2 text-right tabular-nums">
                                    <div>
                                        {formatMoney(
                                            row.overdue_amount,
                                            row.currency,
                                        )}
                                    </div>
                                    {row.overdue_hint && (
                                        <div className="text-xs text-muted-foreground">
                                            {row.overdue_hint}
                                        </div>
                                    )}
                                </td>
                                <td className="px-4 py-2 text-right tabular-nums">
                                    {row.pending ?? '—'}
                                </td>
                                <td className="px-4 py-2 text-right">
                                    <EnterButton row={row} />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

/**
 * D1: inicio, con accesos a lo que el usuario puede abrir (el mismo menú, sin el inicio). RE1: arriba,
 * los indicadores del condominio activo que puede ver y, si trabaja en varios, el resumen de cada uno.
 */
export default function Dashboard({
    indicators,
    summary,
}: {
    indicators: IndicatorGroup[];
    summary?: CondominiumSummary[];
}) {
    const { auth, tenant, navigation, condominiums } = usePage().props;
    const currency = tenant?.currency ?? 'BOB';

    const sections = navigation
        .map((section) => ({
            ...section,
            items: section.items.filter(
                (item) => item.href !== dashboard().url,
            ),
        }))
        .filter((section) => section.items.length > 0);

    return (
        <>
            <Head title="Panel" />
            <div className="space-y-8 p-4">
                <Heading
                    title={`Hola, ${auth.user.name.split(' ')[0]}`}
                    description={
                        tenant
                            ? `Estás en ${tenant.name}.`
                            : condominiums.length === 0 &&
                                !auth.isSuperadmin &&
                                sections.length === 0
                              ? 'Todavía no tenés un condominio asignado. Cuando la administración te invite, lo vas a ver acá.'
                              : undefined
                    }
                />

                <InstallApp />

                {auth.isSuperadmin && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4">
                        <p className="text-sm">
                            Lo que te deben las administradoras, la morosidad de
                            cada condominio y el crecimiento.
                        </p>
                        <Button asChild>
                            <Link href={platformDashboard()}>
                                Ver el tablero de la plataforma
                            </Link>
                        </Button>
                    </div>
                )}

                {indicators.map((group) => (
                    <section
                        key={group.key}
                        className="space-y-3"
                        data-indicator-group={group.key}
                    >
                        <h2 className="text-sm font-medium text-muted-foreground">
                            {group.label}
                        </h2>
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {group.items.map((indicator) => (
                                <IndicatorCard
                                    key={indicator.key}
                                    indicator={indicator}
                                    currency={currency}
                                />
                            ))}
                        </div>
                    </section>
                ))}

                {/* Deferred exige un fallback que no sea null: mientras carga, nada. */}
                <Deferred data="summary" fallback={<></>}>
                    <Summary rows={summary ?? []} />
                </Deferred>

                {sections.map((section) => (
                    <section key={section.key} className="space-y-3">
                        {section.label && (
                            <h2 className="text-sm font-medium text-muted-foreground">
                                {section.label}
                            </h2>
                        )}
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {section.items.map((item) => {
                                const Icon = navIcon(item.icon);

                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        className="flex items-center gap-3 rounded-xl border p-4 transition-colors hover:bg-accent"
                                    >
                                        <span className="flex size-9 items-center justify-center rounded-md bg-primary/10 text-primary">
                                            <Icon className="size-5" />
                                        </span>
                                        <span className="font-medium">
                                            {item.title}
                                        </span>
                                    </Link>
                                );
                            })}
                        </div>
                    </section>
                ))}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Panel', href: dashboard() }],
};
