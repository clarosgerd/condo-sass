import { Head, Link, router } from '@inertiajs/react';
import { Download, Pencil, Plus, Trash2 } from 'lucide-react';
import type { Column, ListingFilters } from '@/components/data-table';
import { DataTable, useListing } from '@/components/data-table';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatFileSize } from '@/lib/format';
import {
    create,
    destroy,
    download,
    edit,
    index,
} from '@/routes/condominium/community/documents';
import type { CommunityDocument, Option, Paginated } from '@/types';

export default function DocumentsIndex({
    documents,
    filters,
    categories,
    can,
}: {
    documents: Paginated<CommunityDocument>;
    filters: ListingFilters & { category: string | null };
    categories: Option[];
    can: { manage: boolean };
}) {
    const { tenant } = useTenant();
    const url = index().url;
    const apply = useListing(url, filters);

    const remove = (document: CommunityDocument) => {
        if (
            confirm(`¿Borrar "${document.title}"? Se borra también el archivo.`)
        ) {
            router.delete(destroy(document.id).url, { preserveScroll: true });
        }
    };

    const columns: Column<CommunityDocument>[] = [
        {
            key: 'title',
            label: 'Documento',
            sortable: true,
            render: (row) => (
                <div className="min-w-0">
                    <a
                        href={download(row.id).url}
                        className="font-medium hover:underline"
                    >
                        {row.title}
                    </a>
                    <p className="truncate text-xs text-muted-foreground">
                        {row.file_name} · {formatFileSize(row.file_size)}
                    </p>
                </div>
            ),
        },
        {
            key: 'category',
            label: 'Categoría',
            render: (row) => (
                <Badge variant="outline">{row.category_label}</Badge>
            ),
        },
        ...(can.manage
            ? [
                  {
                      key: 'roles',
                      label: 'Lo ven',
                      render: (row: CommunityDocument) =>
                          (row.roles_label ?? []).join(', '),
                  },
              ]
            : []),
        {
            key: 'created_at',
            label: 'Subido',
            sortable: true,
            render: (row) =>
                row.created_at
                    ? formatDate(row.created_at, tenant?.timezone)
                    : '—',
        },
        {
            key: 'actions',
            label: '',
            align: 'right',
            render: (row) => (
                <div className="flex justify-end gap-1">
                    <Button variant="ghost" size="icon" asChild>
                        <a
                            href={download(row.id).url}
                            aria-label={`Bajar ${row.title}`}
                        >
                            <Download />
                        </a>
                    </Button>
                    {can.manage && (
                        <>
                            <Button variant="ghost" size="icon" asChild>
                                <Link
                                    href={edit(row.id)}
                                    aria-label={`Editar ${row.title}`}
                                >
                                    <Pencil />
                                </Link>
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                onClick={() => remove(row)}
                                aria-label={`Borrar ${row.title}`}
                            >
                                <Trash2 />
                            </Button>
                        </>
                    )}
                </div>
            ),
        },
    ];

    return (
        <>
            <Head title="Documentos" />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Documentos"
                        description={
                            can.manage
                                ? 'Reglamento, actas y balances del condominio. Cada documento lo ven solo los roles que elijas; la administración ve todos.'
                                : 'Reglamento, actas y balances que la administración compartió con vos.'
                        }
                    />
                    {can.manage && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Subir documento
                            </Link>
                        </Button>
                    )}
                </div>

                <DataTable
                    url={url}
                    rows={documents}
                    columns={columns}
                    filters={filters}
                    rowKey={(row) => row.id}
                    searchPlaceholder="Buscar por título o archivo"
                    emptyMessage="Todavía no hay documentos."
                    filteredMessage="Ningún documento coincide con el filtro."
                    filtered={filters.category !== null}
                    toolbar={
                        <NativeSelect
                            value={filters.category ?? ''}
                            onChange={(event) =>
                                apply({ category: event.target.value })
                            }
                            className="w-48"
                            aria-label="Categoría"
                        >
                            <option value="">Todas las categorías</option>
                            {categories.map((category) => (
                                <option
                                    key={category.value}
                                    value={category.value}
                                >
                                    {category.label}
                                </option>
                            ))}
                        </NativeSelect>
                    }
                />
            </div>
        </>
    );
}

DocumentsIndex.layout = {
    breadcrumbs: [{ title: 'Documentos', href: index() }],
};
