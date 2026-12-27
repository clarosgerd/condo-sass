import { Head, Link } from '@inertiajs/react';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { Fragment, useState } from 'react';
import Heading from '@/components/heading';
import { OrganizationStatusBadge } from '@/components/tenancy/organization-status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDate, formatMoney, formatNumber } from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import { dashboard, overviewExcel } from '@/routes/platform';
import { show } from '@/routes/platform/subscriptions';
import type { OrganizationStatus } from '@/types';

type Bucket = 'current' | 'd1_30' | 'd31_60' | 'd61';

type Residents = {
    overdue: number;
    units_overdue: number;
    issued: number;
    collected: number;
};

type CondominiumRow = {
    id: number;
    name: string;
    units: number;
    last_usage: { month: string; amount: number } | null;
    residents: Residents | null;
};

type OrganizationRow = {
    id: number;
    name: string;
    status: OrganizationStatus;
    plan: string | null;
    units: number;
    max_units: number | null;
    balance: number;
    overdue: number;
    overdue_days: number | null;
    bucket: Bucket | null;
    condominiums: CondominiumRow[];
};

type Overview = {
    today: string;
    finance: {
        months: { month: string; billed: number; collected: number }[];
        balance: number;
        overdue: number;
        owing: number;
        aging: Record<Bucket, number>;
    };
    organizations: OrganizationRow[];
    growth: {
        organizations: number;
        condominiums: number;
        units: number;
        users: number;
        exceeding: number;
        months: { month: string; organizations: number; units: number }[];
    };
};

const BUCKETS: Record<
    Bucket,
    {
        label: string;
        variant: 'default' | 'secondary' | 'outline' | 'destructive';
    }
> = {
    current: { label: 'Al día', variant: 'secondary' },
    d1_30: { label: '1 a 30 días', variant: 'outline' },
    d31_60: { label: '31 a 60 días', variant: 'default' },
    d61: { label: 'Más de 60 días', variant: 'destructive' },
};

function Tile({
    label,
    value,
    hint,
}: {
    label: string;
    value: string;
    hint?: string;
}) {
    return (
        <div className="rounded-xl border p-4">
            <div className="text-sm text-muted-foreground">{label}</div>
            <div className="mt-1 text-2xl font-semibold tabular-nums">
                {value}
            </div>
            {hint && (
                <div className="mt-1 text-xs text-muted-foreground">{hint}</div>
            )}
        </div>
    );
}

const rate = (residents: Residents | null) =>
    residents === null || residents.issued === 0
        ? '—'
        : `${formatNumber(Math.floor((residents.collected * 100) / residents.issued))} %`;

/** PL3: el tablero de consolidación del superadmin. */
export default function PlatformDashboard({
    overview,
}: {
    overview: Overview;
}) {
    const { finance, organizations, growth } = overview;
    const [open, setOpen] = useState<Set<number>>(new Set());
    const thisMonth = finance.months[finance.months.length - 1];

    const toggle = (id: number) =>
        setOpen((current) => {
            const next = new Set(current);

            if (next.has(id)) {
                next.delete(id);
            } else {
                next.add(id);
            }

            return next;
        });

    return (
        <>
            <Head title="Tablero de la plataforma" />

            <div className="space-y-8 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Tablero de la plataforma"
                        description={`Lo que te deben las administradoras, la morosidad de cada condominio y el crecimiento, al ${formatDate(overview.today)}.`}
                    />
                    <Button variant="outline" asChild>
                        <a href={overviewExcel().url}>Descargar Excel</a>
                    </Button>
                </div>

                <section className="space-y-3">
                    <h2 className="text-sm font-medium text-muted-foreground">
                        Finanzas
                    </h2>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <Tile
                            label="Te deben"
                            value={formatMoney(finance.balance)}
                            hint={`${formatNumber(finance.owing)} ${finance.owing === 1 ? 'administradora' : 'administradoras'}`}
                        />
                        <Tile
                            label="Vencido"
                            value={formatMoney(finance.overdue)}
                        />
                        <Tile
                            label="Facturado este mes"
                            value={formatMoney(thisMonth?.billed ?? 0)}
                        />
                        <Tile
                            label="Cobrado este mes"
                            value={formatMoney(thisMonth?.collected ?? 0)}
                        />
                    </div>
                    <div
                        className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                        data-aging
                    >
                        {(Object.keys(BUCKETS) as Bucket[]).map((bucket) => (
                            <Tile
                                key={bucket}
                                label={`Pendiente: ${BUCKETS[bucket].label.toLowerCase()}`}
                                value={formatMoney(finance.aging[bucket])}
                            />
                        ))}
                    </div>
                </section>

                <section className="space-y-3">
                    <h2 className="text-sm font-medium text-muted-foreground">
                        Administradoras y condominios
                    </h2>
                    {organizations.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Todavía no hay administradoras activas.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">
                                            Administradora
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Plan
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium">
                                            Viviendas
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium">
                                            Debe
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium">
                                            Vencido
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Antigüedad
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {organizations.map((organization) => {
                                        const expanded = open.has(
                                            organization.id,
                                        );
                                        const exceeds =
                                            organization.max_units !== null &&
                                            organization.units >
                                                organization.max_units;

                                        return (
                                            <Fragment key={organization.id}>
                                                <tr
                                                    data-organization={
                                                        organization.id
                                                    }
                                                >
                                                    <td className="px-4 py-2">
                                                        <div className="flex items-center gap-2">
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    toggle(
                                                                        organization.id,
                                                                    )
                                                                }
                                                                disabled={
                                                                    organization
                                                                        .condominiums
                                                                        .length ===
                                                                    0
                                                                }
                                                                aria-expanded={
                                                                    expanded
                                                                }
                                                                aria-label={`Condominios de ${organization.name}`}
                                                                className="text-muted-foreground disabled:opacity-30"
                                                            >
                                                                {expanded ? (
                                                                    <ChevronDown className="size-4" />
                                                                ) : (
                                                                    <ChevronRight className="size-4" />
                                                                )}
                                                            </button>
                                                            <Link
                                                                href={show(
                                                                    organization.id,
                                                                )}
                                                                className="font-medium hover:underline"
                                                            >
                                                                {
                                                                    organization.name
                                                                }
                                                            </Link>
                                                            {organization.status !==
                                                                'active' && (
                                                                <OrganizationStatusBadge
                                                                    status={
                                                                        organization.status
                                                                    }
                                                                />
                                                            )}
                                                        </div>
                                                        <div className="pl-6 text-xs text-muted-foreground">
                                                            {formatNumber(
                                                                organization
                                                                    .condominiums
                                                                    .length,
                                                            )}{' '}
                                                            {organization
                                                                .condominiums
                                                                .length === 1
                                                                ? 'condominio'
                                                                : 'condominios'}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-2">
                                                        {organization.plan ??
                                                            'Sin plan'}
                                                    </td>
                                                    <td
                                                        className={`px-4 py-2 text-right ${exceeds ? 'font-medium text-destructive' : ''}`}
                                                    >
                                                        {formatNumber(
                                                            organization.units,
                                                        )}
                                                        {organization.max_units !==
                                                            null &&
                                                            ` de ${formatNumber(organization.max_units)}`}
                                                    </td>
                                                    <td className="px-4 py-2 text-right tabular-nums">
                                                        {formatMoney(
                                                            Math.max(
                                                                0,
                                                                organization.balance,
                                                            ),
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-2 text-right tabular-nums">
                                                        {formatMoney(
                                                            organization.overdue,
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-2">
                                                        {organization.bucket ? (
                                                            <Badge
                                                                variant={
                                                                    BUCKETS[
                                                                        organization
                                                                            .bucket
                                                                    ].variant
                                                                }
                                                            >
                                                                {
                                                                    BUCKETS[
                                                                        organization
                                                                            .bucket
                                                                    ].label
                                                                }
                                                            </Badge>
                                                        ) : (
                                                            <span className="text-muted-foreground">
                                                                Sin deuda
                                                            </span>
                                                        )}
                                                    </td>
                                                </tr>
                                                {expanded && (
                                                    <tr className="bg-muted/30">
                                                        <td
                                                            colSpan={6}
                                                            className="px-4 py-3"
                                                        >
                                                            <CondominiumTable
                                                                condominiums={
                                                                    organization.condominiums
                                                                }
                                                            />
                                                        </td>
                                                    </tr>
                                                )}
                                            </Fragment>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <div className="grid gap-8 lg:grid-cols-2">
                    <section className="space-y-3">
                        <h2 className="text-sm font-medium text-muted-foreground">
                            Últimos 12 meses
                        </h2>
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">
                                            Mes
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium">
                                            Facturado
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium">
                                            Cobrado
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {[...finance.months]
                                        .reverse()
                                        .map((month) => (
                                            <tr key={month.month}>
                                                <td className="px-4 py-2">
                                                    {monthLabel(month.month)}
                                                </td>
                                                <td className="px-4 py-2 text-right tabular-nums">
                                                    {formatMoney(month.billed)}
                                                </td>
                                                <td className="px-4 py-2 text-right tabular-nums">
                                                    {formatMoney(
                                                        month.collected,
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section className="space-y-3">
                        <h2 className="text-sm font-medium text-muted-foreground">
                            Uso y crecimiento
                        </h2>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Tile
                                label="Administradoras activas"
                                value={formatNumber(growth.organizations)}
                                hint={
                                    growth.exceeding > 0
                                        ? `${growth.exceeding} pasan el tope de su plan`
                                        : undefined
                                }
                            />
                            <Tile
                                label="Condominios"
                                value={formatNumber(growth.condominiums)}
                            />
                            <Tile
                                label="Viviendas facturables"
                                value={formatNumber(growth.units)}
                            />
                            <Tile
                                label="Usuarios activos"
                                value={formatNumber(growth.users)}
                            />
                        </div>
                        {growth.months.length > 0 && (
                            <div className="overflow-x-auto rounded-lg border">
                                <table className="w-full text-sm">
                                    <thead className="bg-muted/50 text-left">
                                        <tr>
                                            <th className="px-4 py-2 font-medium">
                                                Mes
                                            </th>
                                            <th className="px-4 py-2 text-right font-medium">
                                                Administradoras cobradas
                                            </th>
                                            <th className="px-4 py-2 text-right font-medium">
                                                Viviendas facturables
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {[...growth.months]
                                            .reverse()
                                            .map((month) => (
                                                <tr key={month.month}>
                                                    <td className="px-4 py-2">
                                                        {monthLabel(
                                                            month.month,
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-2 text-right tabular-nums">
                                                        {formatNumber(
                                                            month.organizations,
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-2 text-right tabular-nums">
                                                        {formatNumber(
                                                            month.units,
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}

function CondominiumTable({
    condominiums,
}: {
    condominiums: CondominiumRow[];
}) {
    return (
        <table className="w-full text-sm" data-condominiums>
            <thead className="text-left text-xs text-muted-foreground">
                <tr>
                    <th className="py-1 pr-4 font-medium">Condominio</th>
                    <th className="py-1 pr-4 text-right font-medium">
                        Viviendas
                    </th>
                    <th className="py-1 pr-4 text-right font-medium">
                        Último uso facturado
                    </th>
                    <th className="py-1 pr-4 text-right font-medium">
                        Deuda vencida de residentes
                    </th>
                    <th className="py-1 pr-4 text-right font-medium">
                        Viviendas en mora
                    </th>
                    <th className="py-1 text-right font-medium">
                        Cobrado del mes
                    </th>
                </tr>
            </thead>
            <tbody>
                {condominiums.map((condominium) => (
                    <tr key={condominium.id}>
                        <td className="py-1 pr-4">{condominium.name}</td>
                        <td className="py-1 pr-4 text-right tabular-nums">
                            {formatNumber(condominium.units)}
                        </td>
                        <td className="py-1 pr-4 text-right tabular-nums">
                            {condominium.last_usage
                                ? `${formatMoney(condominium.last_usage.amount)} (${monthLabel(condominium.last_usage.month)})`
                                : '—'}
                        </td>
                        <td className="py-1 pr-4 text-right tabular-nums">
                            {formatMoney(condominium.residents?.overdue ?? 0)}
                        </td>
                        <td className="py-1 pr-4 text-right tabular-nums">
                            {formatNumber(
                                condominium.residents?.units_overdue ?? 0,
                            )}
                        </td>
                        <td className="py-1 text-right tabular-nums">
                            {rate(condominium.residents)}
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

PlatformDashboard.layout = {
    breadcrumbs: [{ title: 'Tablero', href: dashboard() }],
};
