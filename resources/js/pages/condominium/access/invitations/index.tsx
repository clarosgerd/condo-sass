import { Head, Link } from '@inertiajs/react';
import type {
    InviteDefaults,
    UnitOption,
} from '@/components/access/invite-dialog';
import { InviteDialog } from '@/components/access/invite-dialog';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime, formatNumber } from '@/lib/format';
import { index, show, store } from '@/routes/condominium/access/invitations';
import type { Option } from '@/types';

type Row = {
    id: number;
    name: string;
    type_label: string;
    unit: string | null;
    valid_from: string;
    valid_until: string;
    max_uses: number;
    uses: number;
    status: string;
    status_label: string;
    is_open: boolean;
};

/**
 * N1 (ACC-09): "Mis visitas". El residente invita desde el teléfono y comparte el QR.
 */
export default function MyVisits({
    open,
    past,
    units,
    types,
    defaults,
    max_uses,
}: {
    open: Row[];
    past: Row[];
    units: UnitOption[];
    types: Option[];
    defaults: InviteDefaults;
    max_uses: number;
}) {
    return (
        <>
            <Head title="Mis visitas" />

            <div className="max-w-4xl space-y-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Mis visitas"
                        description="Invitá a quien esperás y compartile el QR: en portería lo muestra y entra sin dar sus datos de nuevo."
                    />
                    <InviteDialog
                        action={store().url}
                        units={units}
                        types={types}
                        defaults={defaults}
                        maxUses={max_uses}
                    />
                </div>

                <section className="space-y-3">
                    <Heading variant="small" title="Vigentes y programadas" />
                    {open.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No tenés invitaciones vigentes.
                        </p>
                    ) : (
                        <InvitationList rows={open} />
                    )}
                </section>

                {past.length > 0 && (
                    <section className="space-y-3">
                        <Heading variant="small" title="Anteriores" />
                        <InvitationList rows={past} />
                    </section>
                )}
            </div>
        </>
    );
}

function InvitationList({ rows }: { rows: Row[] }) {
    const { timezone } = useTenant();

    return (
        <ul className="divide-y rounded-lg border">
            {rows.map((row) => (
                <li key={row.id}>
                    <Link
                        href={show(row.id)}
                        className="flex items-start justify-between gap-3 px-4 py-3 text-sm hover:bg-muted/50"
                    >
                        <div className="min-w-0 space-y-1">
                            <p className="font-medium break-words">
                                {row.name}
                            </p>
                            <p className="text-muted-foreground">
                                {[row.type_label, row.unit]
                                    .filter(Boolean)
                                    .join(' · ')}
                                {row.max_uses > 1 &&
                                    ` · ${formatNumber(row.uses)} de ${formatNumber(row.max_uses)} ingresos`}
                            </p>
                            <p className="text-muted-foreground tabular-nums">
                                {formatDateTime(row.valid_from, timezone)} a{' '}
                                {formatDateTime(row.valid_until, timezone)}
                            </p>
                        </div>
                        <Badge
                            variant={
                                row.status === 'active'
                                    ? 'default'
                                    : row.is_open
                                      ? 'secondary'
                                      : 'outline'
                            }
                            className="shrink-0"
                        >
                            {row.status_label}
                        </Badge>
                    </Link>
                </li>
            ))}
        </ul>
    );
}

MyVisits.layout = {
    breadcrumbs: [{ title: 'Mis visitas', href: index() }],
};
