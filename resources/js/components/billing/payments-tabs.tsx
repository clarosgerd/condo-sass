import { Link, usePage } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import { edit } from '@/routes/condominium/billing/bank-account';
import { index as debts } from '@/routes/condominium/billing/debts';
import { index as requests } from '@/routes/condominium/billing/payment-requests';
import { index } from '@/routes/condominium/billing/payments';
import { index as qrPayments } from '@/routes/condominium/billing/qr-payments';
import { index as refunds } from '@/routes/condominium/billing/refunds';
import type { PaymentRequestStatus } from '@/types';

/**
 * Pestañas de Abonos: el estado de deudas por vivienda (H1), los abonos registrados (G1), las solicitudes de los residentes con cuántas
 * esperan revisión (G3), los pagos por QR si el condominio los usa (W2), los reintegros (G4) y la cuenta bancaria que ven los residentes (G3, solo
 * quien maneja la cobranza).
 */
export function PaymentsTabs({
    active,
    pending,
    canManageBank,
}: {
    active: 'debts' | 'payments' | 'requests' | 'qr' | 'refunds' | 'bank';
    pending: number;
    canManageBank: boolean;
}) {
    // null: el condominio no cobra por QR.
    const { qr_review: qrReview } = usePage<{ qr_review: number | null }>()
        .props;
    const counts: Record<string, number> = {
        requests: pending,
        qr: qrReview ?? 0,
    };
    const tabs = [
        { key: 'debts', label: 'Estado de deudas', href: debts() },
        { key: 'payments', label: 'Últimos abonos', href: index() },
        { key: 'requests', label: 'Solicitudes de pago', href: requests() },
        ...(qrReview === null
            ? []
            : [{ key: 'qr', label: 'Pagos por QR', href: qrPayments() }]),
        { key: 'refunds', label: 'Reintegros', href: refunds() },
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
                    {(counts[tab.key] ?? 0) > 0 && (
                        <Badge
                            variant="destructive"
                            aria-label={`${counts[tab.key]} sin revisar`}
                        >
                            {counts[tab.key]}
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
