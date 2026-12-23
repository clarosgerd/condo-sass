import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { formatDate } from '@/lib/format';
import { index } from '@/routes/condominium/staff';

type Row = {
    id: number;
    name: string;
    document_number: string | null;
    phone: string | null;
    position_label: string;
    starts_on: string;
    ends_on: string | null;
    notes: string | null;
    state: 'current' | 'upcoming';
};

/** PE1: quién trabaja en el condominio: el personal que asignó la administradora. */
export default function CondominiumStaff({
    assignments,
}: {
    assignments: Row[];
}) {
    return (
        <>
            <Head title="Personal" />

            <div className="max-w-4xl space-y-6 p-4">
                <Heading
                    title="Personal"
                    description="Quién trabaja en el condominio. Lo asigna la administradora; para cambiar algo, pedíselo a ella."
                />

                {assignments.length === 0 ? (
                    <p className="rounded-lg border p-6 text-sm text-muted-foreground">
                        La administradora todavía no asignó personal a este
                        condominio.
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border text-sm">
                        {assignments.map((row) => (
                            <li
                                key={row.id}
                                className="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                                data-staff={row.name}
                            >
                                <div className="space-y-1">
                                    <p className="font-medium">
                                        {row.name}
                                        <span className="font-normal text-muted-foreground">
                                            {' '}
                                            · {row.position_label}
                                        </span>
                                    </p>
                                    <p className="text-muted-foreground">
                                        {[
                                            row.document_number &&
                                                `CI ${row.document_number}`,
                                            row.phone,
                                            `desde ${formatDate(row.starts_on)}${row.ends_on ? ` hasta ${formatDate(row.ends_on)}` : ''}`,
                                            row.notes,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                </div>
                                {row.state === 'upcoming' && (
                                    <Badge variant="outline">Por empezar</Badge>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

CondominiumStaff.layout = {
    breadcrumbs: [{ title: 'Personal', href: index() }],
};
