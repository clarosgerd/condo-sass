import type { ListingFilters } from '@/components/data-table';
import { NativeSelect } from '@/components/tenancy/native-select';
import type { Option } from '@/types';

export type TaskFilterValues = ListingFilters & {
    status: string;
    category: number | null;
    priority: string | null;
    assignee: string;
};

/** Los filtros de las tareas. statuses, solo en la lista; assignees, solo para quien ve todas. */
export function TaskFilters({
    filters,
    apply,
    statuses,
    categories,
    priorities,
    assignees,
}: {
    filters: TaskFilterValues;
    apply: (changes: Record<string, string>) => void;
    statuses?: Option[];
    categories: Option[];
    priorities: Option[];
    assignees: Option[];
}) {
    const select = (
        key: 'status' | 'priority' | 'category' | 'assignee',
        label: string,
        all: string | null,
        options: Option[],
    ) => (
        <NativeSelect
            value={String(filters[key] ?? '')}
            onChange={(event) => apply({ [key]: event.target.value })}
            className="w-44"
            aria-label={label}
        >
            {all !== null && <option value="">{all}</option>}
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </NativeSelect>
    );

    return (
        <>
            {statuses && select('status', 'Estado', null, statuses)}
            {select('category', 'Categoría', 'Toda categoría', categories)}
            {select('priority', 'Prioridad', 'Toda prioridad', priorities)}
            {assignees.length > 0 &&
                select('assignee', 'Responsable', 'Todo responsable', [
                    { value: 'none', label: 'Sin asignar' },
                    ...assignees,
                ])}
        </>
    );
}
