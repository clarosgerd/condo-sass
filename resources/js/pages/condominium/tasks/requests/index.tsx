import { Head, Link } from '@inertiajs/react';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import { TasksHeader } from '@/components/tasks/tasks-header';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime } from '@/lib/format';
import { board } from '@/routes/condominium/tasks';
import { index, show } from '@/routes/condominium/tasks/requests';
import type { InboxRequest, Option, Paginated } from '@/types';

/** T2 (TAR-07): las solicitudes que esperan respuesta, y las ya respondidas. */
export default function RequestInbox({
    requests,
    filters,
    statuses,
    pending,
    can,
}: {
    requests: Paginated<InboxRequest>;
    filters: ListingFilters & { status: string };
    statuses: Option[];
    pending: number;
    can: { view_all: boolean; create: boolean };
}) {
    const { tenant } = useTenant();
    const url = index().url;
    const apply = useListing(url, filters);

    const columns: Column<InboxRequest>[] = [
        {
            key: 'title',
            label: 'Solicitud',
            render: (request) => (
                <>
                    <Link
                        href={show(request.id)}
                        className="font-medium hover:underline"
                    >
                        {request.title}
                    </Link>
                    <p className="text-muted-foreground">
                        {[request.category, request.location]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                </>
            ),
        },
        ...(can.create
            ? [
                  {
                      key: 'user',
                      label: 'La envió',
                      render: (request: InboxRequest) => request.user ?? '—',
                  },
              ]
            : []),
        {
            key: 'created_at',
            label: 'Fecha',
            sortable: true,
            render: (request) =>
                formatDateTime(request.created_at, tenant?.timezone),
        },
        {
            key: 'status',
            label: 'Estado',
            render: (request) => (
                <>
                    <Badge variant="secondary">{request.status_label}</Badge>
                    {request.task && (
                        <p className="text-muted-foreground">
                            Tarea {request.task.number}
                        </p>
                    )}
                </>
            ),
        },
    ];

    return (
        <>
            <Head title="Solicitudes" />

            <div className="space-y-6 p-4">
                <TasksHeader active="requests" pending={pending} can={can} />

                <DataTable
                    url={url}
                    rows={requests}
                    columns={columns}
                    filters={filters}
                    rowKey={(request) => request.id}
                    searchPlaceholder="Buscar en las solicitudes"
                    emptyMessage="No hay solicitudes sin responder."
                    filteredMessage="Ninguna solicitud coincide con el filtro."
                    filtered={filters.status !== 'pending'}
                    toolbar={
                        <NativeSelect
                            value={filters.status}
                            onChange={(event) =>
                                apply({ status: event.target.value })
                            }
                            className="w-44"
                            aria-label="Estado"
                        >
                            {statuses.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </NativeSelect>
                    }
                />
            </div>
        </>
    );
}

RequestInbox.layout = {
    breadcrumbs: [
        { title: 'Tareas', href: board() },
        { title: 'Solicitudes', href: index() },
    ],
};
