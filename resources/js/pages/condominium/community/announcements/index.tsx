import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable } from '@/components/data-table';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime } from '@/lib/format';
import {
    create,
    index,
    show,
} from '@/routes/condominium/community/announcements';
import type { AnnouncementAdminRow, Paginated } from '@/types';

export default function AnnouncementsIndex({
    announcements,
    filters,
}: {
    announcements: Paginated<AnnouncementAdminRow>;
    filters: ListingFilters;
}) {
    const { tenant } = useTenant();

    const columns: Column<AnnouncementAdminRow>[] = [
        {
            key: 'title',
            label: 'Comunicado',
            sortable: true,
            render: (row) => (
                <Link
                    href={show(row.id)}
                    className="font-medium hover:underline"
                >
                    {row.title}
                </Link>
            ),
        },
        {
            key: 'audience',
            label: 'Para',
            render: (row) => row.audience_label,
        },
        {
            key: 'published_at',
            label: 'Publicado',
            sortable: true,
            render: (row) =>
                row.published_at === null ? (
                    <Badge variant="outline">Borrador</Badge>
                ) : (
                    formatDateTime(row.published_at, tenant?.timezone)
                ),
        },
        {
            key: 'reads',
            label: 'Lecturas',
            align: 'right',
            render: (row) =>
                row.audience_size === null
                    ? '—'
                    : `${row.reads} de ${row.audience_size}`,
        },
    ];

    return (
        <>
            <Head title="Comunicados" />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Comunicados"
                        description="Escribí un borrador, elegí a quién va y publicalo: le llega un correo a cada persona de la audiencia. Las lecturas cuentan cuando lo abren."
                    />
                    <Button asChild>
                        <Link href={create()}>
                            <Plus />
                            Nuevo comunicado
                        </Link>
                    </Button>
                </div>

                <DataTable
                    url={index().url}
                    rows={announcements}
                    columns={columns}
                    filters={filters}
                    rowKey={(row) => row.id}
                    searchPlaceholder="Buscar por título o texto"
                    emptyMessage="Todavía no hay comunicados."
                    filteredMessage="Ningún comunicado coincide con la búsqueda."
                />
            </div>
        </>
    );
}

AnnouncementsIndex.layout = {
    breadcrumbs: [{ title: 'Comunicados', href: index() }],
};
