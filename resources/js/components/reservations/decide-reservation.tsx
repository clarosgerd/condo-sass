import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { Field } from '@/components/tenancy/field';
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
import { Input } from '@/components/ui/input';
import { formatLongDay } from '@/lib/format';
import { approve, reject } from '@/routes/condominium/reservations';
import type { Reservation } from '@/types';

/**
 * RS4 (RES-05): aprobar un pedido pendiente (un clic) o rechazarlo con un motivo, que le llega al
 * residente. Rechazarlo libera el horario.
 */
export function DecideReservation({
    reservation,
}: {
    reservation: Reservation;
}) {
    const [open, setOpen] = useState(false);
    const [approving, setApproving] = useState(false);
    const form = useForm({ note: '' });
    const errors = form.errors as Record<string, string | undefined>;
    const started = new Date(reservation.starts_at) <= new Date();

    const accept = () => {
        setApproving(true);
        router.post(
            approve(reservation.id).url,
            {},
            { preserveScroll: true, onFinish: () => setApproving(false) },
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(reject(reservation.id).url, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <div className="flex justify-end gap-1">
            {!started && (
                <Button
                    size="sm"
                    onClick={accept}
                    disabled={approving}
                    aria-label={`Aprobar el pedido de ${reservation.unit}`}
                >
                    Aprobar
                </Button>
            )}
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogTrigger asChild>
                    <Button
                        variant="outline"
                        size="sm"
                        aria-label={`Rechazar el pedido de ${reservation.unit}`}
                    >
                        Rechazar
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <form onSubmit={submit} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle>Rechazar el pedido</DialogTitle>
                            <DialogDescription>
                                {reservation.amenity} · {reservation.unit} ·{' '}
                                {formatLongDay(reservation.date)},{' '}
                                {reservation.start} a {reservation.end}. El
                                residente recibe el motivo y el horario queda
                                libre.
                            </DialogDescription>
                        </DialogHeader>
                        <Field
                            id={`note_${reservation.id}`}
                            label="Motivo"
                            error={errors.note}
                        >
                            <Input
                                id={`note_${reservation.id}`}
                                value={form.data.note}
                                onChange={(event) =>
                                    form.setData('note', event.target.value)
                                }
                                maxLength={500}
                                required
                                placeholder="Ese día hay mantenimiento del salón"
                            />
                        </Field>
                        {errors.reservation && (
                            <p className="text-sm text-destructive">
                                {errors.reservation}
                            </p>
                        )}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setOpen(false)}
                            >
                                Volver
                            </Button>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={form.processing}
                            >
                                Rechazar el pedido
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
