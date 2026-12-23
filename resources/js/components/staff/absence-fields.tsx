import { NativeSelect } from '@/components/tenancy/native-select';
import { Field } from '@/components/tenancy/field';
import { Input } from '@/components/ui/input';
import type { StaffOption } from '@/types';

export type AbsenceFormData = {
    kind: string;
    starts_on: string;
    ends_on: string;
    notes: string;
};

/** PE2 (PER-04): motivo, fechas y notas de una ausencia; lo usan la ficha y el condominio. */
export function AbsenceFields({
    data,
    errors,
    onChange,
    kinds,
}: {
    data: AbsenceFormData;
    errors: Partial<Record<keyof AbsenceFormData, string>>;
    onChange: (key: keyof AbsenceFormData, value: string) => void;
    kinds: StaffOption[];
}) {
    const set = onChange;

    return (
        <>
            <Field id="absence_kind" label="Motivo" error={errors.kind}>
                <NativeSelect
                    id="absence_kind"
                    value={data.kind}
                    onChange={(event) => set('kind', event.target.value)}
                >
                    {kinds.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <Field
                id="absence_starts_on"
                label="Desde"
                error={errors.starts_on}
            >
                <Input
                    id="absence_starts_on"
                    type="date"
                    value={data.starts_on}
                    onChange={(event) => set('starts_on', event.target.value)}
                    required
                />
            </Field>
            <Field id="absence_ends_on" label="Hasta" error={errors.ends_on}>
                <Input
                    id="absence_ends_on"
                    type="date"
                    min={data.starts_on}
                    value={data.ends_on}
                    onChange={(event) => set('ends_on', event.target.value)}
                    required
                />
            </Field>
            <Field id="absence_notes" label="Notas" error={errors.notes}>
                <Input
                    id="absence_notes"
                    value={data.notes}
                    onChange={(event) => set('notes', event.target.value)}
                    maxLength={255}
                />
            </Field>
        </>
    );
}
