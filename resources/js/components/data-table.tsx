import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import { ExportMenu } from '@/components/export-menu';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

/**
 * C8: listado con búsqueda, orden y paginación. El servidor hace el trabajo (App\Shared\Http\Listing):
 * acá solo se arma la query y se navega con Inertia, sin perder el estado de la página.
 */

export type ListingFilters = {
    q: string;
    sort: string | null;
    direction: 'asc' | 'desc';
    per_page: number;
    [key: string]: string | number | null;
};

export type Column<T> = {
    key: string;
    label: string;
    /** Si el servidor lo acepta en `sort`. */
    sortable?: boolean;
    align?: 'left' | 'right';
    className?: string;
    render: (row: T) => ReactNode;
};

const PER_PAGE = [10, 25, 50, 100];

/** Aplica cambios a los filtros. Cualquier cambio que no sea de página vuelve a la página 1. */
export function useListing(url: string, filters: ListingFilters) {
    return (changes: Record<string, string | number | null>) => {
        const params: Record<string, string | number> = {};

        for (const [key, value] of Object.entries({ ...filters, ...changes })) {
            if (value !== null && value !== '') {
                params[key] = value;
            }
        }

        if (!('page' in changes)) {
            delete params.page;
        }

        router.get(url, params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };
}

export function DataTable<T>({
    url,
    rows,
    columns,
    filters,
    rowKey,
    searchPlaceholder = 'Buscar',
    emptyMessage,
    filteredMessage = 'Nada coincide con la búsqueda.',
    toolbar,
    filtered = false,
    exportType,
}: {
    url: string;
    rows: Paginated<T>;
    columns: Column<T>[];
    filters: ListingFilters;
    rowKey: (row: T) => string | number;
    searchPlaceholder?: string;
    emptyMessage: string;
    filteredMessage?: string;
    /** Filtros extra (selects) que usan useListing. */
    toolbar?: ReactNode;
    /** Si hay filtros extra aplicados (además de la búsqueda). */
    filtered?: boolean;
    /** J1: el tipo de exportación registrado en el servidor (p. ej. billing.payments). */
    exportType?: string;
}) {
    const apply = useListing(url, filters);
    const [search, setSearch] = useState(filters.q);
    const applyRef = useRef(apply);

    useEffect(() => {
        applyRef.current = apply;
    });

    useEffect(() => {
        if (search === filters.q) {
            return;
        }

        const timer = setTimeout(() => applyRef.current({ q: search }), 300);

        return () => clearTimeout(timer);
    }, [search, filters.q]);

    const isFiltered = filtered || filters.q !== '';

    const toggleSort = (key: string) => {
        const direction =
            filters.sort === key && filters.direction === 'asc'
                ? 'desc'
                : 'asc';
        apply({ sort: key, direction });
    };

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center gap-3">
                <Input
                    type="search"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    placeholder={searchPlaceholder}
                    className="w-64"
                    aria-label="Buscar"
                />
                {toolbar}
                {isFiltered && (
                    <Button
                        variant="ghost"
                        onClick={() => {
                            setSearch('');
                            router.get(
                                url,
                                {},
                                { preserveScroll: true, replace: true },
                            );
                        }}
                    >
                        Limpiar
                    </Button>
                )}
                {exportType && (
                    <div className="ml-auto">
                        <ExportMenu type={exportType} filters={filters} />
                    </div>
                )}
            </div>

            {rows.data.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {isFiltered ? filteredMessage : emptyMessage}
                </p>
            ) : (
                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left text-muted-foreground">
                            <tr>
                                {columns.map((column) => (
                                    <th
                                        key={column.key}
                                        className={cn(
                                            'px-4 py-2 font-medium',
                                            column.align === 'right' &&
                                                'text-right',
                                        )}
                                        aria-sort={
                                            filters.sort === column.key
                                                ? filters.direction === 'asc'
                                                    ? 'ascending'
                                                    : 'descending'
                                                : undefined
                                        }
                                    >
                                        {column.sortable ? (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    toggleSort(column.key)
                                                }
                                                className={cn(
                                                    'inline-flex items-center gap-1 hover:text-foreground',
                                                    column.align === 'right' &&
                                                        'flex-row-reverse',
                                                )}
                                            >
                                                {column.label}
                                                <SortIcon
                                                    active={
                                                        filters.sort ===
                                                        column.key
                                                    }
                                                    direction={
                                                        filters.direction
                                                    }
                                                />
                                            </button>
                                        ) : (
                                            column.label
                                        )}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.data.map((row) => (
                                <tr key={rowKey(row)} className="border-t">
                                    {columns.map((column) => (
                                        <td
                                            key={column.key}
                                            className={cn(
                                                'px-4 py-2',
                                                column.align === 'right' &&
                                                    'text-right',
                                                column.className,
                                            )}
                                        >
                                            {column.render(row)}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {rows.total > 0 && (
                <div className="flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground">
                    <div className="flex items-center gap-2">
                        <span>
                            {rows.from}–{rows.to} de {rows.total}
                        </span>
                        <NativeSelect
                            value={String(filters.per_page)}
                            onChange={(event) =>
                                apply({ per_page: Number(event.target.value) })
                            }
                            className="h-8 w-20"
                            aria-label="Filas por página"
                        >
                            {PER_PAGE.map((size) => (
                                <option key={size} value={size}>
                                    {size}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    {rows.last_page > 1 && (
                        <nav
                            className="flex items-center gap-1"
                            aria-label="Paginación"
                        >
                            {pages(rows.current_page, rows.last_page).map(
                                (page, i) =>
                                    page === null ? (
                                        <span key={`gap-${i}`} className="px-2">
                                            …
                                        </span>
                                    ) : (
                                        <Button
                                            key={page}
                                            size="sm"
                                            variant={
                                                page === rows.current_page
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            aria-current={
                                                page === rows.current_page
                                                    ? 'page'
                                                    : undefined
                                            }
                                            onClick={() => apply({ page })}
                                        >
                                            {page}
                                        </Button>
                                    ),
                            )}
                        </nav>
                    )}
                </div>
            )}
        </div>
    );
}

function SortIcon({
    active,
    direction,
}: {
    active: boolean;
    direction: 'asc' | 'desc';
}) {
    if (!active) {
        return <ArrowUpDown className="size-3.5 opacity-50" />;
    }

    return direction === 'asc' ? (
        <ArrowUp className="size-3.5" />
    ) : (
        <ArrowDown className="size-3.5" />
    );
}

/** Primera, última y las vecinas de la actual; null es un salto. */
function pages(current: number, last: number): (number | null)[] {
    const wanted = new Set([1, last, current - 1, current, current + 1]);
    const result: (number | null)[] = [];
    let previous = 0;

    for (let page = 1; page <= last; page++) {
        if (!wanted.has(page)) {
            continue;
        }

        if (page - previous > 1) {
            result.push(null);
        }

        result.push(page);
        previous = page;
    }

    return result;
}
