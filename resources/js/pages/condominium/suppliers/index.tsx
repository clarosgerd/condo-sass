import { Head, Link } from '@inertiajs/react';
import { Phone } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index as manage } from '@/routes/condominium/billing/suppliers';
import { directory } from '@/routes/condominium/suppliers';
import type { Option, RecommendedSupplier } from '@/types';

/**
 * SD1 (ACC-21): los proveedores que recomienda la administración, por rubro, para que el residente
 * los llame directamente.
 */
export default function RecommendedSuppliers({
    suppliers,
    categories,
    category,
    can,
}: {
    suppliers: RecommendedSupplier[];
    categories: Option[];
    category: string | null;
    can: { manage: boolean };
}) {
    const tabs = [{ value: null, label: 'Todos' }, ...categories];

    return (
        <>
            <Head title="Proveedores recomendados" />

            <div className="max-w-5xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Proveedores recomendados"
                        description="Los que recomienda la administración. Los llamás vos y el trabajo lo arreglás con ellos."
                    />
                    {can.manage && (
                        <Button variant="outline" asChild>
                            <Link href={manage()}>Elegir cuáles</Link>
                        </Button>
                    )}
                </div>

                {categories.length > 1 && (
                    <nav className="flex flex-wrap gap-2" aria-label="Rubro">
                        {tabs.map((tab) => (
                            <Button
                                key={tab.value ?? 'all'}
                                variant={
                                    category === tab.value
                                        ? 'default'
                                        : 'outline'
                                }
                                size="sm"
                                asChild
                            >
                                <Link
                                    href={directory({
                                        query: tab.value
                                            ? { rubro: tab.value }
                                            : {},
                                    })}
                                    preserveScroll
                                >
                                    {tab.label}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                )}

                {suppliers.length === 0 ? (
                    <p className="text-muted-foreground">
                        {can.manage
                            ? 'Todavía no recomendaste a ningún proveedor. Marcalo en Cobranza → Proveedores.'
                            : 'La administración todavía no recomendó proveedores.'}
                    </p>
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {suppliers.map((supplier) => (
                            <li
                                key={supplier.id}
                                data-supplier={supplier.name}
                                className="flex flex-col gap-2 rounded-xl border p-4"
                            >
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-semibold">
                                        {supplier.name}
                                    </span>
                                    <Badge variant="outline">
                                        {supplier.category_label}
                                    </Badge>
                                </div>
                                {supplier.contact_name && (
                                    <p className="text-sm text-muted-foreground">
                                        {supplier.contact_name}
                                    </p>
                                )}
                                {supplier.public_note && (
                                    <p className="text-sm">
                                        {supplier.public_note}
                                    </p>
                                )}
                                <div className="mt-auto pt-2">
                                    <Button size="sm" asChild>
                                        <a href={`tel:${supplier.phone}`}>
                                            <Phone />
                                            {supplier.phone}
                                        </a>
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

RecommendedSuppliers.layout = {
    breadcrumbs: [{ title: 'Proveedores recomendados', href: directory() }],
};
