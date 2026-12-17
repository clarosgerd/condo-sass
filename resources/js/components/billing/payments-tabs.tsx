import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import { edit } from '@/routes/condominium/billing/bank-account';
import { index as requests } from '@/routes/condominium/billing/payment-requests';
import { index } from '@/routes/condominium/billing/payments';
import type { PaymentRequestStatus } from '@/types';

/**
 * Pestañas de Abonos: los abonos registrados (G1), las solicitudes de los residentes con cuántas
 * esperan revisión (G3) y la cuenta bancaria que ven (G3, solo quien maneja la cobranza).
 */
export function PaymentsTabs({
    active,
    pending,
    canManageBank,
}: {
    active: 'payments' | 'requests' | 'bank';
    pending: number;
    canManageBank: boolean;
}) {
    const tabs = [
        { key: 'payments', label: 'Últimos abonos', href: index() },
        { key: 'requests', label: 'Solicitudes de pago', href: requests() },
        ...(canManageBank
            ? [{ key: 'bank', label: 'Cuenta bancaria', href: edit() }]
            : []),
    ];

    return (
        <nav className="flex gap-1 border-b" aria-label="Vistas de abonos">
            {tabs.map((tab) => (
                <Link
                    key={tab.key}
                    href={tab.href}
                    className={cn(
                        '-mb-px flex items-center gap-2 border-b-2 px-3 py-2 text-sm',
                        active === tab.key
                            ? 'border-primary font-medium'
                            : 'border-transparent text-muted-foreground hover:text-foreground',
                    )}
                    aria-current={active === tab.key ? 'page' : undefined}
                >
                    {tab.label}
                    {tab.key === 'requests' && pending > 0 && (
                        <Badge
                            variant="destructive"
                            aria-label={`${pending} sin revisar`}
                        >
                            {pending}
                        </Badge>
                    )}
                </Link>
            ))}
        </nav>
    );
}

/** Insignia del estado de una solicitud. */
export function requestStatusVariant(
    status: PaymentRequestStatus,
): 'default' | 'secondary' | 'destructive' {
    return status === 'approved'
        ? 'default'
        : status === 'rejected'
          ? 'destructive'
          : 'secondary';
}
