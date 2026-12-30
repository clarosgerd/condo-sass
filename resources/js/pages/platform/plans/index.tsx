import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatMoney, formatNumber } from '@/lib/format';
import { create, edit, index } from '@/routes/platform/plans';
import type { Plan } from '@/types';

type Row = Plan & { organizations_count: number };

export default function PlansIndex({ plans }: { plans: Row[] }) {
    return (
        <>
            <Head title="Planes" />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Planes"
                        description="Por cantidad de viviendas: suscripción, precio por vivienda y cobro por uso. Superar el tope solo genera un aviso."
                    />
                    <Button asChild>
                        <Link href={create()}>Nuevo plan</Link>
                    </Button>
                </div>

                {plans.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Todavía no hay planes.
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-2 font-medium">
                                        Nombre
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Viviendas
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Cobro mensual
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Administradoras
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Estado
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {plans.map((plan) => (
                                    <tr key={plan.id}>
                                        <td className="px-4 py-2">
                                            <Link
                                                href={edit(plan.id)}
                                                className="font-medium hover:underline"
                                            >
                                                {plan.name}
                                            </Link>
                                            {plan.is_demo && (
                                                <Badge
                                                    variant="outline"
                                                    className="ml-2"
                                                >
                                                    Demo
                                                </Badge>
                                            )}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {unitsRange(plan)}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {plan.is_demo
                                                ? 'Sin cobro'
                                                : plan.monthly_price === null
                                                  ? 'Por definir'
                                                  : formatMoney(
                                                        plan.monthly_price
                                                            .amount,
                                                        plan.monthly_price
                                                            .currency,
                                                    )}
                                            {!plan.is_demo && (
                                                <div className="text-xs text-muted-foreground">
                                                    {plan.unit_price &&
                                                        `+ ${formatMoney(plan.unit_price.amount, plan.unit_price.currency)} por vivienda `}
                                                    + {plan.usage_rate} por uso
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {plan.organizations_count}
                                        </td>
                                        <td className="px-4 py-2">
                                            <Badge
                                                variant={
                                                    plan.is_active
                                                        ? 'secondary'
                                                        : 'outline'
                                                }
                                            >
                                                {plan.is_active
                                                    ? 'Disponible'
                                                    : 'Desactivado'}
                                            </Badge>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </>
    );
}

/** SP1: "hasta 50", "51 a 150", "más de 150" o "sin tope". */
function unitsRange(plan: Plan): string {
    if (plan.max_units === null) {
        return plan.min_units && plan.min_units > 1
            ? `Más de ${formatNumber(plan.min_units - 1)}`
            : 'Sin tope';
    }

    return plan.min_units && plan.min_units > 1
        ? `${formatNumber(plan.min_units)} a ${formatNumber(plan.max_units)}`
        : `Hasta ${formatNumber(plan.max_units)}`;
}

PlansIndex.layout = {
    breadcrumbs: [{ title: 'Planes', href: index() }],
};
