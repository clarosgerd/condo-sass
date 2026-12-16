import { Head } from '@inertiajs/react';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { index } from '@/routes/condominium/audit';
import type { Option, Paginated } from '@/types';

type Change = { field: string; old: string | null; new: string | null };

type Row = {
    id: number;
    event: string | null;
    event_label: string;
    type: string | null;
    label: string | null;
    causer: string | null;
    date: string | null;
    changes: Change[];
};

const columns: Column<Row>[] = [
    {
        key: 'date',
        label: 'Fecha',
        sortable: true,
        className: 'whitespace-nowrap align-top',
        render: (activity) => activity.date ?? '—',
    },
    {
        key: 'causer',
        label: 'Quién',
        sortable: true,
        className: 'align-top',
        render: (activity) =>
            activity.causer ?? (
                <span className="text-muted-foreground">Sistema</span>
            ),
    },
    {
        key: 'event',
        label: 'Qué',
        className: 'align-top',
        render: (activity) => (
            <div className="space-y-1">
                <Badge variant="outline">{activity.event_label}</Badge>
                <div>
                    <span className="text-muted-foreground">
                        {activity.type}
                    </span>{' '}
                    <span className="font-medium">{activity.label}</span>
                </div>
            </div>
        ),
    },
    {
        key: 'changes',
        label: 'Cambios',
        className: 'align-top',
        render: (activity) =>
            activity.changes.length === 0 ? (
                <span className="text-muted-foreground">—</span>
            ) : (
                <ul className="space-y-0.5">
                    {activity.changes.map((change) => (
                        <li key={change.field}>
                            <span className="text-muted-foreground">
                                {change.field}:
                            </span>{' '}
                            {change.old !== null && (
                                <>
                                    <span className="line-through opacity-60">
                                        {change.old}
                                    </span>{' '}
                                    →{' '}
                                </>
                            )}
                            {change.new ?? '—'}
                        </li>
                    ))}
                </ul>
            ),
    },
];

export default function AuditIndex({
    activities,
    filters,
    events,
}: {
    activities: Paginated<Row>;
    filters: ListingFilters & { event: string | null };
    events: Option[];
}) {
    const url = index().url;
    const apply = useListing(url, filters);

    return (
        <>
            <Head title="Auditoría" />

            <div className="space-y-6 p-4">
                <Heading
                    title="Auditoría"
                    description="Quién creó, cambió o borró qué en este condominio, y los roles que se asignaron o quitaron."
                />

                <DataTable
                    url={url}
                    rows={activities}
                    columns={columns}
                    filters={filters}
                    rowKey={(activity) => activity.id}
                    searchPlaceholder="Buscar por registro o persona"
                    emptyMessage="Todavía no hay actividad."
                    filtered={filters.event !== null}
                    toolbar={
                        <NativeSelect
                            value={filters.event ?? ''}
                            onChange={(event) =>
                                apply({ event: event.target.value })
                            }
                            className="w-48"
                            aria-label="Acción"
                        >
                            <option value="">Todas las acciones</option>
                            {events.map((event) => (
                                <option key={event.value} value={event.value}>
                                    {event.label}
                                </option>
                            ))}
                        </NativeSelect>
                    }
                />
            </div>
        </>
    );
}

AuditIndex.layout = {
    breadcrumbs: [{ title: 'Auditoría', href: index() }],
};
