import { Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { calendar, create, index } from '@/routes/condominium/reservations';

/** RS3: título, pestañas Calendario / Lista y el botón para reservar. */
export function ReservationsHeader({
    current,
    canManage,
    newQuery,
    pending = 0,
    awaitingPayment = 0,
    depositsToClose = 0,
}: {
    current: 'calendar' | 'list';
    canManage: boolean;
    newQuery?: Record<string, string | number>;
    pending?: number;
    awaitingPayment?: number;
    depositsToClose?: number;
}) {
    const tab = (key: 'calendar' | 'list', label: string, href: string) => (
        <Link
            href={href}
            aria-current={current === key ? 'page' : undefined}
            className={cn(
                'rounded-md px-3 py-1.5 text-sm font-medium',
                current === key
                    ? 'bg-background shadow-xs'
                    : 'text-muted-foreground hover:text-foreground',
            )}
        >
            {label}
        </Link>
    );

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <Heading
                    title="Reservas"
                    description="Pendientes, esperando pago y aprobadas ocupan el horario. Una cancelada lo deja libre."
                />
                {canManage && (
                    <Button asChild>
                        <Link href={create({ query: newQuery ?? {} })}>
                            Nueva reserva
                        </Link>
                    </Button>
                )}
            </div>
            {pending > 0 && (
                <Link
                    href={index({ query: { status: 'pending' } })}
                    data-pending-requests
                    className="flex items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
                >
                    <span>
                        {pending === 1
                            ? '1 pedido de reserva espera tu respuesta.'
                            : `${pending} pedidos de reserva esperan tu respuesta.`}
                    </span>
                    <span className="font-medium underline">Ver</span>
                </Link>
            )}
            {awaitingPayment > 0 && (
                <Link
                    href={index({ query: { status: 'awaiting_payment' } })}
                    data-awaiting-payment
                    className="flex items-center justify-between gap-3 rounded-lg border px-4 py-3 text-sm"
                >
                    <span>
                        {awaitingPayment === 1
                            ? '1 reserva espera que confirmes el pago.'
                            : `${awaitingPayment} reservas esperan que confirmes el pago.`}
                    </span>
                    <span className="font-medium underline">Ver</span>
                </Link>
            )}
            {depositsToClose > 0 && (
                <Link
                    href={index({ query: { status: 'deposit' } })}
                    data-deposits-to-close
                    className="flex items-center justify-between gap-3 rounded-lg border px-4 py-3 text-sm"
                >
                    <span>
                        {depositsToClose === 1
                            ? '1 garantía espera que la devuelvas o la retengas.'
                            : `${depositsToClose} garantías esperan que las devuelvas o las retengas.`}
                    </span>
                    <span className="font-medium underline">Ver</span>
                </Link>
            )}
            <nav
                aria-label="Vistas de reservas"
                className="inline-flex gap-1 rounded-lg bg-muted p-1"
            >
                {tab('calendar', 'Calendario', calendar().url)}
                {tab('list', 'Lista', index().url)}
            </nav>
        </div>
    );
}
