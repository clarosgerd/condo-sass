import { Head, Link, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import { InstallApp } from '@/components/install-app';
import { navIcon } from '@/lib/nav-icons';
import { dashboard } from '@/routes';

/**
 * D1: inicio. Por ahora, accesos a lo que el usuario puede abrir (el mismo menú, sin el inicio);
 * los indicadores llegan con cada módulo.
 */
export default function Dashboard() {
    const { auth, tenant, navigation, condominiums } = usePage().props;

    const sections = navigation
        .map((section) => ({
            ...section,
            items: section.items.filter(
                (item) => item.href !== dashboard().url,
            ),
        }))
        .filter((section) => section.items.length > 0);

    return (
        <>
            <Head title="Panel" />
            <div className="space-y-8 p-4">
                <Heading
                    title={`Hola, ${auth.user.name.split(' ')[0]}`}
                    description={
                        tenant
                            ? `Estás en ${tenant.name}.`
                            : condominiums.length === 0 &&
                                !auth.isSuperadmin &&
                                sections.length === 0
                              ? 'Todavía no tenés un condominio asignado. Cuando la administración te invite, lo vas a ver acá.'
                              : undefined
                    }
                />

                <InstallApp />

                {sections.map((section) => (
                    <section key={section.key} className="space-y-3">
                        {section.label && (
                            <h2 className="text-sm font-medium text-muted-foreground">
                                {section.label}
                            </h2>
                        )}
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {section.items.map((item) => {
                                const Icon = navIcon(item.icon);

                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        className="flex items-center gap-3 rounded-xl border p-4 transition-colors hover:bg-accent"
                                    >
                                        <span className="flex size-9 items-center justify-center rounded-md bg-primary/10 text-primary">
                                            <Icon className="size-5" />
                                        </span>
                                        <span className="font-medium">
                                            {item.title}
                                        </span>
                                    </Link>
                                );
                            })}
                        </div>
                    </section>
                ))}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Panel', href: dashboard() }],
};
