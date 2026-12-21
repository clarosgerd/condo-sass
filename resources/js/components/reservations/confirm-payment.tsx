import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { formatLongDay, formatMoney } from '@/lib/format';
import { confirmPayment } from '@/routes/condominium/reservations';
import type { Reservation } from '@/types';

/**
 * RP1 (RES-08): la administración confirma que llegó lo que se paga al reservar. La reserva queda
 * aprobada y se le avisa al residente.
 */
export function ConfirmPayment({ reservation }: { reservation: Reservation }) {
    const [open, setOpen] = useState(false);
    const [sending, setSending] = useState(false);
    const amount = formatMoney(reservation.amount_to_confirm);

    const confirm = () => {
        setSending(true);
        router.post(
            confirmPayment(reservation.id).url,
            {},
            {
                preserveScroll: true,
                onSuccess: () => setOpen(false),
                onFinish: () => setSending(false),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    size="sm"
                    aria-label={`Confirmar el pago de ${reservation.unit}`}
                >
                    Confirmar pago
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Confirmar el pago</DialogTitle>
                    <DialogDescription>
                        {reservation.amenity} · {reservation.unit} ·{' '}
                        {formatLongDay(reservation.date)}, {reservation.start} a{' '}
                        {reservation.end}. ¿Llegó el pago de {amount}? La
                        reserva queda aprobada y le avisamos al residente.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setOpen(false)}
                    >
                        Volver
                    </Button>
                    <Button onClick={confirm} disabled={sending}>
                        Sí, llegó {amount}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
