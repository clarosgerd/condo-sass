import { Head, Link, router } from '@inertiajs/react';
import { FileWarning, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { create, index, show, start } from '@/routes/organization/staff';

type Row = {
    id: number;
    name: string;
    document_number: string | null;
    phone: string | null;
    position_label: string;
    is_active: boolean;
    condominiums: string[];
    documents_due: number;
};

type Status = 'active' | 'inactive' | 'all';

/** PE1: el personal de la administradora, con dónde trabaja cada uno. */
export default function StaffIndex({
    organization,
    organizations,
    filters,
    counts,
    members,
}: {
    organization: { id: number; name: string };
    organizations: { id: number; name: string }[];
    filters: { status: Status; search: string };
    counts: { active: number; inactive: number };
    members: Row[];
}) {
    const [search, setSearch] = useState(filters.search);
    const apply = (next: Partial<{ status: Status; search: string }>) =>
        router.get(
            index(organization.id).url,
            { ...filters, ...next },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        apply({ search });
    };

    return (
        <>
            <Head title="Personal" />

            <div className="max-w-5xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Personal"
                        description={`Limpieza, guardias y mantenimiento de ${organization.name}. Cada persona puede trabajar en varios condominios.`}
                    />
                    <Button asChild>
                        <Link href={create(organization.id)}>
                            <Plus />
                            Nueva persona
                        </Link>
                    </Button>
                </div>

                {organizations.length > 1 && (
                    <NativeSelect
                        value={organization.id}
                        onChange={(event) =>
                            router.get(index(Number(event.target.value)).url)
                        }
                        className="w-64"
                        aria-label="Administradora"
                    >
                        {organizations.map((option) => (
                            <option key={option.id} value={option.id}>
                                {option.name}
                            </option>
                        ))}
                    </NativeSelect>
                )}

                <div className="flex flex-wrap items-center gap-3">
                    <form onSubmit={submit} className="flex gap-2">
                        <Input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Buscar por nombre o CI"
                            aria-label="Buscar"
                            className="w-64"
                        />
                        <Button type="submit" variant="outline">
                            Buscar
                        </Button>
                    </form>
                    <NativeSelect
                        value={filters.status}
                        onChange={(event) =>
                            apply({ status: event.target.value as Status })
                        }
                        className="w-48"
                        aria-label="Estado"
                    >
                        <option value="active">
                            Activos ({counts.active})
                        </option>
                        <option value="inactive">
                            Desactivados ({counts.inactive})
                        </option>
                        <option value="all">Todos</option>
                    </NativeSelect>
                </div>

                {members.length === 0 ? (
                    <p className="rounded-lg border p-6 text-sm text-muted-foreground">
                        {counts.active + counts.inactive === 0
                            ? 'Todavía no hay nadie cargado. Empezá con «Nueva persona».'
                            : 'Nadie coincide con el filtro.'}
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border text-sm">
                        {members.map((member) => (
                            <li
                                key={member.id}
                                className="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                                data-member={member.name}
                            >
                                <div className="min-w-0 space-y-1">
                                    <Link
                                        href={show([
                                            organization.id,
                                            member.id,
                                        ])}
                                        className="font-medium hover:underline"
                                    >
                                        {member.name}
                                    </Link>
                                    <p className="text-muted-foreground">
                                        {[
                                            member.position_label,
                                            member.document_number &&
                                                `CI ${member.document_number}`,
                                            member.phone,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    {member.condominiums.length === 0
                                        ? member.is_active && (
                                              <span className="text-muted-foreground">
                                                  Sin asignar
                                              </span>
                                          )
                                        : member.condominiums.map((name) => (
                                              <Badge
                                                  key={name}
                                                  variant="secondary"
                                              >
                                                  {name}
                                              </Badge>
                                          ))}
                                    {member.documents_due > 0 && (
                                        <Badge
                                            variant="destructive"
                                            data-documents-due
                                        >
                                            <FileWarning />
                                            {member.documents_due === 1
                                                ? '1 documento vence'
                                                : `${member.documents_due} documentos vencen`}
                                        </Badge>
                                    )}
                                    {!member.is_active && (
                                        <Badge variant="outline">
                                            Desactivada
                                        </Badge>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

StaffIndex.layout = {
    breadcrumbs: [{ title: 'Personal', href: start() }],
};
