import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import Heading from '@/components/heading';
import { CatalogDialog } from '@/components/tasks/catalog-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { catalogs, index } from '@/routes/condominium/tasks';
import categoriesRoutes from '@/routes/condominium/tasks/categories';
import locationsRoutes from '@/routes/condominium/tasks/locations';
import type { CatalogItem, Option } from '@/types';

export default function TaskCatalogs({
    categories,
    locations,
    kinds,
}: {
    categories: CatalogItem[];
    locations: CatalogItem[];
    kinds: Option[];
}) {
    const dialog = (
        kind: 'category' | 'location',
        trigger: ReactNode,
        item?: CatalogItem,
    ) =>
        kind === 'category' ? (
            <CatalogDialog
                title={item ? 'Editar categoría' : 'Nueva categoría'}
                item={item}
                kinds={kinds}
                storeUrl={categoriesRoutes.store().url}
                updateUrl={(id) => categoriesRoutes.update(id).url}
                trigger={trigger}
            />
        ) : (
            <CatalogDialog
                title={item ? 'Editar ubicación' : 'Nueva ubicación'}
                item={item}
                storeUrl={locationsRoutes.store().url}
                updateUrl={(id) => locationsRoutes.update(id).url}
                trigger={trigger}
            />
        );

    const list = (
        kind: 'category' | 'location',
        title: string,
        items: CatalogItem[],
    ) => (
        <section className="space-y-3">
            <div className="flex items-center justify-between gap-4">
                <h2 className="font-medium">{title}</h2>
                {dialog(
                    kind,
                    <Button variant="outline" size="sm">
                        Agregar
                    </Button>,
                )}
            </div>
            <ul className="divide-y rounded-lg border text-sm">
                {items.map((item) => (
                    <li
                        key={item.id}
                        className="flex items-center justify-between gap-3 px-4 py-2"
                    >
                        <span
                            className={
                                item.is_active ? '' : 'text-muted-foreground'
                            }
                        >
                            {item.name}
                            {item.kind_label && (
                                <span className="text-muted-foreground">
                                    {' '}
                                    · {item.kind_label}
                                </span>
                            )}
                        </span>
                        <span className="flex items-center gap-2">
                            {!item.is_active && (
                                <Badge variant="outline">Inactiva</Badge>
                            )}
                            {dialog(
                                kind,
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    aria-label={`Editar ${item.name}`}
                                >
                                    Editar
                                </Button>,
                                item,
                            )}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );

    return (
        <>
            <Head title="Categorías y ubicaciones" />

            <div className="max-w-5xl space-y-6 p-4">
                <Heading
                    title="Categorías y ubicaciones"
                    description="Para ordenar las tareas. Una inactiva deja de ofrecerse, pero las tareas que ya la tienen la conservan."
                />
                <div className="grid items-start gap-8 md:grid-cols-2">
                    {list('category', 'Categorías', categories)}
                    {list('location', 'Ubicaciones', locations)}
                </div>
            </div>
        </>
    );
}

TaskCatalogs.layout = {
    breadcrumbs: [
        { title: 'Tareas', href: index() },
        { title: 'Categorías y ubicaciones', href: catalogs() },
    ],
};
