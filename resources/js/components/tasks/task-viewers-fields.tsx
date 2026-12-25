import { useState } from 'react';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Option } from '@/types';

/**
 * TV1 (TAR-13): quién más ve una tarea privada. El personal la ve entera, comenta y sube fotos; las
 * viviendas ven lo mismo que en una pública.
 */
export function TaskViewersFields({
    staff,
    units,
    staffIds,
    unitIds,
    onChange,
    errors,
}: {
    /** Quienes hacen tareas, sin el responsable. */
    staff: Option[];
    units: Option[];
    staffIds: number[];
    unitIds: number[];
    onChange: (key: 'staff_ids' | 'unit_ids', ids: number[]) => void;
    errors: { staff_ids?: string; unit_ids?: string };
}) {
    const [search, setSearch] = useState('');
    const shown = units.filter(
        (unit) =>
            unitIds.includes(Number(unit.value)) ||
            unit.label.toLowerCase().includes(search.trim().toLowerCase()),
    );

    const toggle = (
        key: 'staff_ids' | 'unit_ids',
        list: number[],
        id: number,
        checked: boolean,
    ) =>
        onChange(
            key,
            checked
                ? [...list, id].sort((a, b) => a - b)
                : list.filter((value) => value !== id),
        );

    return (
        <fieldset
            className="space-y-4 rounded-lg border p-4"
            data-form="viewers"
        >
            <legend className="px-1 font-medium">Quién más la ve</legend>
            <p className="text-sm text-muted-foreground">
                Además de la administración, el directorio y el responsable.
            </p>

            {staff.length > 0 && (
                <div className="space-y-2">
                    <p className="text-sm font-medium">Personal</p>
                    <p className="text-xs text-muted-foreground">
                        La ven entera, comentan y suben fotos. El estado lo
                        cambia el responsable.
                    </p>
                    <div className="flex flex-wrap gap-4">
                        {staff.map((person) => {
                            const id = Number(person.value);

                            return (
                                <div
                                    key={person.value}
                                    className="flex items-center gap-2"
                                >
                                    <Checkbox
                                        id={`staff-${id}`}
                                        checked={staffIds.includes(id)}
                                        onCheckedChange={(checked) =>
                                            toggle(
                                                'staff_ids',
                                                staffIds,
                                                id,
                                                checked === true,
                                            )
                                        }
                                    />
                                    <Label htmlFor={`staff-${id}`}>
                                        {person.label}
                                    </Label>
                                </div>
                            );
                        })}
                    </div>
                    <InputError message={errors.staff_ids} />
                </div>
            )}

            <div className="space-y-2">
                <p className="text-sm font-medium">
                    Viviendas
                    {unitIds.length > 0 && (
                        <span className="font-normal text-muted-foreground">
                            {' '}
                            · {unitIds.length} elegidas
                        </span>
                    )}
                </p>
                <p className="text-xs text-muted-foreground">
                    Sus residentes ven el título, la categoría, la ubicación y
                    en qué está, como en una visible para todos. Sirve para una
                    filtración que afecta a dos departamentos.
                </p>
                {units.length > 12 && (
                    <Input
                        id="unit-search"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Buscar vivienda"
                        className="max-w-xs"
                    />
                )}
                <div className="flex max-h-56 flex-wrap gap-x-4 gap-y-2 overflow-y-auto">
                    {shown.map((unit) => {
                        const id = Number(unit.value);

                        return (
                            <div
                                key={unit.value}
                                className="flex items-center gap-2"
                            >
                                <Checkbox
                                    id={`unit-${id}`}
                                    checked={unitIds.includes(id)}
                                    onCheckedChange={(checked) =>
                                        toggle(
                                            'unit_ids',
                                            unitIds,
                                            id,
                                            checked === true,
                                        )
                                    }
                                />
                                <Label htmlFor={`unit-${id}`}>
                                    {unit.label}
                                </Label>
                            </div>
                        );
                    })}
                </div>
                <InputError message={errors.unit_ids} />
            </div>
        </fieldset>
    );
}
