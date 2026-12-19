import { Head, Link } from '@inertiajs/react';
import type { EnteredVisit } from '@/components/access/entered-visits';
import { EnteredVisits } from '@/components/access/entered-visits';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { entries, index } from '@/routes/condominium/access/invitations';

/** Q2 (ACC-12): todos los ingresos que ve el residente. */
export default function Entries({
    visits,
    page,
    prev_page_url,
    next_page_url,
}: {
    visits: EnteredVisit[];
    page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}) {
    return (
        <>
            <Head title="Quiénes entraron" />

            <div className="max-w-4xl space-y-6 p-4">
                <Heading
                    title="Quiénes entraron"
                    description="Las visitas de tu vivienda y las que invitaste vos. Las que invita otra persona de tu vivienda las ve solo ella."
                />

                {visits.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {page > 1
                            ? 'No hay más visitas.'
                            : 'Todavía no entró ninguna visita.'}
                    </p>
                ) : (
                    <EnteredVisits rows={visits} />
                )}

                {(prev_page_url !== null || next_page_url !== null) && (
                    <div className="flex items-center justify-between gap-3">
                        <PageLink url={prev_page_url} label="Más nuevas" />
                        <PageLink url={next_page_url} label="Más viejas" />
                    </div>
                )}
            </div>
        </>
    );
}

function PageLink({ url, label }: { url: string | null; label: string }) {
    return url === null ? (
        <Button variant="outline" size="sm" disabled>
            {label}
        </Button>
    ) : (
        <Button variant="outline" size="sm" asChild>
            <Link href={url}>{label}</Link>
        </Button>
    );
}

Entries.layout = {
    breadcrumbs: [
        { title: 'Mis visitas', href: index() },
        { title: 'Quiénes entraron', href: entries() },
    ],
};
