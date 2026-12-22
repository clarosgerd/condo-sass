import { useForm } from '@inertiajs/react';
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
import { formatLongDay, formatMoney } from '@/lib/format';
import { cancel } from '@/routes/condominium/reservations';
import type { Reservation } from '@/types';

/**
 * RS2: cancelar una reserva, con un motivo opcional. Libera el horario. RS4: el residente la usa con
 * la ruta de "Mis reservas". RP3: si tiene cargos, dice antes cuánto se devuelve y cuánto se pierde.
 */
export function CancelReservationDialog({
    reservation,
    url,
}: {
    reservation: Reservation;
    url?: string;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '' });
    const preview = reservation.cancel_preview;
    // Con url es el residente (Mis reservas); sin url, la administración.
    const resident = url !== undefined;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(url ?? cancel(reservation.id).url, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    variant="ghost"
                    size="sm"
                    aria-label={`Cancelar la reserva de ${reservation.unit}`}
                >
                    Cancelar
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Cancelar la reserva</DialogTitle>
                        <DialogDescription>
                            {reservation.amenity} · {reservation.unit} ·{' '}
                            {formatLongDay(reservation.date)},{' '}
                            {reservation.start} a {reservation.end}. El horario
                            queda libre para otra vivienda.
                        </DialogDescription>
                    </DialogHeader>
                    {preview && (preview.refund > 0 || preview.kept > 0) && (
                        <div
                            data-cancel-preview
                            className="space-y-1 rounded-md bg-muted px-3 py-2 text-sm"
                        >
                            {preview.refund > 0 && (
                                <p>
                                    {resident
                                        ? `Te devolvemos ${formatMoney(preview.refund)}.`
                                        : `Se devuelven ${formatMoney(preview.refund)}: quedan a favor de ${reservation.unit} para registrar el reintegro.`}
                                </p>
                            )}
                            {preview.kept > 0 && (
                                <p className="font-medium text-destructive">
                                    Lo pagado de la reserva (
                                    {formatMoney(preview.kept)}) no se devuelve:
                                    faltan menos días que los que pide el área.
                                </p>
                            )}
                        </div>
                    )}
                    <Field
                        id={`reason_${reservation.id}`}
                        label="Motivo (opcional)"
                        error={form.errors.reason}
                    >
                        <Input
                            id={`reason_${reservation.id}`}
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                            maxLength={500}
                            placeholder="Mantenimiento de la piscina"
                        />
                    </Field>
                    {'reservation' in form.errors && (
                        <p className="text-sm text-destructive">
                            {
                                (form.errors as Record<string, string>)
                                    .reservation
                            }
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
                            Cancelar la reserva
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
