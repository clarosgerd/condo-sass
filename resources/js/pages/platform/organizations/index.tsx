import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { OrganizationStatusBadge } from '@/components/tenancy/organization-status-badge';
import { Button } from '@/components/ui/button';
import { create, edit, index } from '@/routes/platform/organizations';
import type { Organization, Paginated } from '@/types';

type Row = Organization & { condominiums_count: number };

export default function OrganizationsIndex({
    organizations,
}: {
    organizations: Paginated<Row>;
}) {
    return (
        <>
            <Head title="Administradoras" />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Administradoras"
                        description="Empresas que administran condominios en la plataforma."
                    />
                    <Button asChild>
                        <Link href={create()}>Nueva administradora</Link>
                    </Button>
                </div>

                {organizations.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Todavía no hay administradoras.
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-2 font-medium">
                                        Nombre
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        País
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Plan
                                    </th>
                                    <th className="px-4 py-2 text-right font-medium">
                                        Condominios
                                    </th>
                                    <th className="px-4 py-2 font-medium">
                                        Estado
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {organizations.data.map((organization) => (
                                    <tr
                                        key={organization.id}
                                        className="border-t"
                                    >
                                        <td className="px-4 py-2">
                                            <Link
                                                href={edit(organization.id)}
                                                className="font-medium hover:underline"
                                            >
                                                {organization.name}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-2">
                                            {organization.country}
                                        </td>
                                        <td className="px-4 py-2">
                                            {organization.plan ?? '—'}
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {organization.condominiums_count}
                                        </td>
                                        <td className="px-4 py-2">
                                            <OrganizationStatusBadge
                                                status={organization.status}
                                            />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {organizations.last_page > 1 && (
                    <div className="flex items-center justify-between text-sm text-muted-foreground">
                        <span>
                            Página {organizations.current_page} de{' '}
                            {organizations.last_page} ({organizations.total})
                        </span>
                        <div className="flex gap-2">
                            {organizations.prev_page_url && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={organizations.prev_page_url}>
                                        Anterior
                                    </Link>
                                </Button>
                            )}
                            {organizations.next_page_url && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={organizations.next_page_url}>
                                        Siguiente
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

OrganizationsIndex.layout = {
    breadcrumbs: [{ title: 'Administradoras', href: index() }],
};
