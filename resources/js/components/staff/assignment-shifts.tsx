import { router } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ShiftForm } from '@/components/staff/shift-form';
import { Button } from '@/components/ui/button';
import { formatShiftDays, formatShiftHours } from '@/lib/staff';
import { destroy, store, update } from '@/routes/organization/staff/shifts';
import type { StaffShift } from '@/types';

/** PE2 (PER-03): los turnos de una asignación en la ficha, con su alta y edición. */
export function AssignmentShifts({
    organizationId,
    memberId,
    assignmentId,
    shifts,
    ended,
}: {
    organizationId: number;
    memberId: number;
    assignmentId: number;
    shifts: StaffShift[];
    ended: boolean;
}) {
    const key: [number, number, number] = [
        organizationId,
        memberId,
        assignmentId,
    ];
    const [editing, setEditing] = useState<number | 'new' | null>(null);

    const remove = (shift: StaffShift) => {
        if (confirm(`¿Quitar el turno de ${formatShiftDays(shift.days)}?`)) {
            router.delete(destroy([...key, shift.id]).url, {
                preserveScroll: true,
            });
        }
    };

    return (
        <div className="w-full space-y-2 border-t pt-3" data-shifts>
            {shifts.length === 0 && (
                <p className="text-muted-foreground">Sin turnos cargados.</p>
            )}
            {shifts.map((shift) =>
                editing === shift.id ? (
                    <ShiftForm
                        key={shift.id}
                        url={update([...key, shift.id]).url}
                        method="put"
                        shift={shift}
                        idPrefix={`shift_${shift.id}`}
                        onDone={() => setEditing(null)}
                    />
                ) : (
                    <div
                        key={shift.id}
                        className="flex items-center justify-between gap-2"
                        data-shift={formatShiftDays(shift.days)}
                    >
                        <span>
                            <span className="font-medium">
                                {formatShiftDays(shift.days)}
                            </span>{' '}
                            · {formatShiftHours(shift)}
                            <span className="text-muted-foreground">
                                {' '}
                                · {shift.tolerance_minutes} min de tolerancia
                            </span>
                        </span>
                        {!ended && (
                            <span className="flex">
                                <Button
                                    size="icon"
                                    variant="ghost"
                                    onClick={() => setEditing(shift.id)}
                                    aria-label="Editar el turno"
                                >
                                    <Pencil />
                                </Button>
                                <Button
                                    size="icon"
                                    variant="ghost"
                                    onClick={() => remove(shift)}
                                    aria-label="Quitar el turno"
                                >
                                    <Trash2 />
                                </Button>
                            </span>
                        )}
                    </div>
                ),
            )}
            {!ended &&
                (editing === 'new' ? (
                    <ShiftForm
                        url={store(key).url}
                        method="post"
                        shift={null}
                        idPrefix={`shift_new_${assignmentId}`}
                        onDone={() => setEditing(null)}
                    />
                ) : (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => setEditing('new')}
                    >
                        Agregar turno
                    </Button>
                ))}
        </div>
    );
}
