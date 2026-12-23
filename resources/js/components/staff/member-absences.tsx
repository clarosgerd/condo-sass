import { router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { AbsenceFields } from '@/components/staff/absence-fields';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { destroy, store } from '@/routes/organization/staff/absences';
import type { StaffOption } from '@/types';

export type MemberAbsence = {
    id: number;
    kind_label: string;
    starts_on: string;
    ends_on: string;
    notes: string | null;
    replacements: string[];
};

/** PE2 (PER-04): las ausencias de una persona en su ficha. Quién la cubre lo elige cada condominio. */
export function MemberAbsences({
    organizationId,
    memberId,
    active,
    absences,
    kinds,
    today,
}: {
    organizationId: number;
    memberId: number;
    active: boolean;
    absences: MemberAbsence[];
    kinds: StaffOption[];
    today: string;
}) {
    const key: [number, number] = [organizationId, memberId];
    const form = useForm({
        kind: kinds[0]?.value ?? '',
        starts_on: today,
        ends_on: today,
        notes: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store(key).url, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };
    const remove = (absence: MemberAbsence) => {
        if (
            confirm(
                `¿Quitar la ausencia del ${formatDate(absence.starts_on)}? También se quitan sus reemplazos.`,
            )
        ) {
            router.delete(destroy([...key, absence.id]).url, {
                preserveScroll: true,
            });
        }
    };

    return (
        <section className="space-y-3">
            <h2 className="font-medium">Ausencias</h2>
            {absences.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Sin permisos, vacaciones ni bajas cargadas.
                </p>
            ) : (
                <ul className="divide-y rounded-lg border text-sm">
                    {absences.map((absence) => (
                        <li
                            key={absence.id}
                            className="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                            data-absence={absence.kind_label}
                        >
                            <div className="space-y-1">
                                <p className="font-medium">
                                    {absence.kind_label}
                                    <span className="font-normal text-muted-foreground">
                                        {' '}
                                        · {formatDate(
                                            absence.starts_on,
                                        )} al{' '}
                                        {formatDate(absence.ends_on)}
                                    </span>
                                </p>
                                <p className="text-muted-foreground">
                                    {absence.replacements.length > 0
                                        ? `La cubre ${absence.replacements.join(' · ')}`
                                        : 'Sin reemplazo elegido'}
                                    {absence.notes && ` · ${absence.notes}`}
                                </p>
                            </div>
                            <Button
                                size="icon"
                                variant="ghost"
                                onClick={() => remove(absence)}
                                aria-label="Quitar la ausencia"
                            >
                                <Trash2 />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            {active && (
                <details className="rounded-lg border p-4">
                    <summary className="cursor-pointer text-sm font-medium">
                        Cargar una ausencia
                    </summary>
                    <form onSubmit={submit} className="space-y-4 pt-4">
                        <div className="grid items-start gap-4 sm:grid-cols-2">
                            <AbsenceFields
                                data={form.data}
                                errors={form.errors}
                                onChange={(field, value) =>
                                    form.setData(field, value)
                                }
                                kinds={kinds}
                            />
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Vale en todos sus condominios. Quién la cubre lo
                            elige la administración de cada uno.
                        </p>
                        <Button type="submit" disabled={form.processing}>
                            Cargar
                        </Button>
                    </form>
                </details>
            )}
        </section>
    );
}
