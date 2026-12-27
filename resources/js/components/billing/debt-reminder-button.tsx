import { router } from '@inertiajs/react';
import { MessageCircle } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime } from '@/lib/format';
import { reminder as reminderRoute } from '@/routes/condominium/billing/debts';
import type { DebtReminder } from '@/types';

const MISSING = {
    contact: 'La vivienda no tiene responsable de pago.',
    phone: 'El responsable de pago no tiene celular cargado: agregalo en su ficha de residente.',
} as const;

/**
 * WP1 (BIL-16): abre WhatsApp con el recordatorio de deuda, en el chat del responsable de pago. El
 * enlace lo abre el navegador; al tocarlo se anota la fecha, para no repetir el aviso.
 */
export function DebtReminderButton({
    unitId,
    reminder,
}: {
    unitId: number;
    reminder: DebtReminder;
}) {
    const { tenant } = useTenant();
    const last = reminder.last_at
        ? `Último: ${formatDateTime(reminder.last_at, tenant?.timezone)}`
        : null;

    return (
        <span className="inline-flex flex-col items-end gap-0.5">
            {reminder.url === null ? (
                <Button
                    variant="outline"
                    size="sm"
                    disabled
                    title={
                        reminder.missing ? MISSING[reminder.missing] : undefined
                    }
                >
                    <MessageCircle />
                    WhatsApp
                </Button>
            ) : (
                <Button variant="outline" size="sm" asChild>
                    <a
                        href={reminder.url}
                        target="_blank"
                        rel="noreferrer"
                        title={`Recordatorio de deuda a ${reminder.phone}`}
                        onClick={() =>
                            router.post(
                                reminderRoute(unitId).url,
                                {},
                                { preserveScroll: true, preserveState: true },
                            )
                        }
                    >
                        <MessageCircle />
                        WhatsApp
                    </a>
                </Button>
            )}
            {last && (
                <span className="text-xs text-muted-foreground">{last}</span>
            )}
            {reminder.missing && (
                <span className="text-xs text-muted-foreground">
                    {reminder.missing === 'phone'
                        ? 'Sin celular'
                        : 'Sin responsable'}
                </span>
            )}
        </span>
    );
}
