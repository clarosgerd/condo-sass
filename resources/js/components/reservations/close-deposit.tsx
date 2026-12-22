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
import { closeDeposit } from '@/routes/condominium/reservations';
import type { Reservation } from '@/types';

/**
 * RP4 (RES-08): después del uso, la administración cierra la garantía. Entera o nada: se devuelve
 * (queda a favor de la vivienda para el reintegro) o se retiene toda, con motivo.
 */
export function CloseDeposit({ reservation }: { reservation: Reservation }) {
    const [open, setOpen] = useState(false);
    const form = useForm<{ outcome: 'returned' | 'kept'; note: string }>({
        outcome: 'returned',
        note: '',
    });
    const amount = formatMoney(reservation.deposit);
    const kept = form.data.outcome === 'kept';

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(closeDeposit(reservation.id).url, {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    const option = (
        value: 'returned' | 'kept',
        title: string,
        hint: string,
    ) => (
        <label className="flex cursor-pointer gap-3 rounded-md border p-3 text-sm has-[:checked]:border-primary">
            <input
                type="radio"
                name={`outcome_${reservation.id}`}
                value={value}
                checked={form.data.outcome === value}
                onChange={() => form.setData('outcome', value)}
                className="mt-0.5"
            />
            <span>
                <span className="block font-medium">{title}</span>
                <span className="text-muted-foreground">{hint}</span>
            </span>
        </label>
    );

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    size="sm"
                    aria-label={`Cerrar la garantía de ${reservation.unit}`}
                >
                    Cerrar garantía
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Cerrar la garantía</DialogTitle>
                        <DialogDescription>
                            {reservation.amenity} · {reservation.unit} ·{' '}
                            {formatLongDay(reservation.date)},{' '}
                            {reservation.start} a {reservation.end}. Garantía de{' '}
                            {amount}.
                        </DialogDescription>
                    </DialogHeader>
                    <fieldset className="space-y-2" data-deposit-options>
                        <legend className="sr-only">
                            Qué hacer con la garantía
                        </legend>
                        {option(
                            'returned',
                            'Devolverla entera',
                            'Queda a favor de la vivienda: registrá el reintegro en efectivo o transferencia desde su abono.',
                        )}
                        {option(
                            'kept',
                            'Retenerla entera',
                            'Si se rompió algo o el área quedó sin limpiar. Le avisamos al residente con el motivo.',
                        )}
                    </fieldset>
                    {kept && (
                        <Field
                            id={`deposit_note_${reservation.id}`}
                            label="Motivo"
                            error={form.errors.note}
                        >
                            <Input
                                id={`deposit_note_${reservation.id}`}
                                value={form.data.note}
                                onChange={(event) =>
                                    form.setData('note', event.target.value)
                                }
                                maxLength={500}
                                required
                                placeholder="Se rompió una silla"
                            />
                        </Field>
                    )}
                    {(['outcome', 'reservation'] as const).map(
                        (key) =>
                            key in form.errors && (
                                <p
                                    key={key}
                                    className="text-sm text-destructive"
                                >
                                    {
                                        (form.errors as Record<string, string>)[
                                            key
                                        ]
                                    }
                                </p>
                            ),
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
                            variant={kept ? 'destructive' : 'default'}
                            disabled={form.processing}
                        >
                            {kept ? `Retener ${amount}` : `Devolver ${amount}`}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
