import { Head } from '@inertiajs/react';
import { formatDateTime, formatNumber } from '@/lib/format';

type Invitation = {
    name: string;
    host: string;
    condominium: string;
    address: string | null;
    timezone: string;
    unit: string | null;
    valid_from: string;
    valid_until: string;
    max_uses: number;
    instructions: string | null;
    code: string;
    qr: string;
};

const CLOSED: Record<string, string> = {
    used: 'Esta invitación ya se usó.',
    expired: 'Esta invitación ya venció.',
    revoked: 'Esta invitación fue anulada.',
};

/**
 * N2 (ACC-09): lo que ve el invitado al abrir el enlace, sin cuenta. Lo muestra en portería.
 */
export default function VisitInvitation({
    status,
    invitation,
}: {
    status: string;
    invitation: Invitation | null;
}) {
    if (invitation === null) {
        return (
            <>
                <Head title="Invitación" />
                <p className="text-center text-sm">
                    {CLOSED[status] ?? 'Esta invitación ya no sirve.'} Pedile
                    otra a quien te invitó.
                </p>
            </>
        );
    }

    const { timezone } = invitation;

    return (
        <>
            <Head title={`Visita a ${invitation.condominium}`} />

            <div className="space-y-6 text-center">
                <div className="space-y-1">
                    <p className="text-lg font-semibold">
                        {invitation.condominium}
                    </p>
                    {invitation.address && (
                        <p className="text-sm text-muted-foreground">
                            {invitation.address}
                        </p>
                    )}
                </div>

                <div className="flex flex-col items-center gap-2">
                    <img
                        src={invitation.qr}
                        alt="QR para portería"
                        className="size-72 max-w-full rounded-md border bg-white p-2"
                    />
                    <p className="text-sm text-muted-foreground">
                        Mostralo en portería. Si no se puede leer, dictá este
                        código:
                    </p>
                    <p className="font-mono text-2xl font-semibold tracking-widest">
                        {invitation.code}
                    </p>
                </div>

                <dl className="divide-y rounded-lg border text-left text-sm">
                    <Row label="Invitado" value={invitation.name} />
                    <Row
                        label="Te espera"
                        value={[invitation.host, invitation.unit]
                            .filter(Boolean)
                            .join(' · ')}
                    />
                    <Row
                        label="Desde"
                        value={formatDateTime(invitation.valid_from, timezone)}
                    />
                    <Row
                        label="Hasta"
                        value={formatDateTime(invitation.valid_until, timezone)}
                    />
                    {invitation.max_uses > 1 && (
                        <Row
                            label="Sirve para"
                            value={`${formatNumber(invitation.max_uses)} personas`}
                        />
                    )}
                    {invitation.instructions && (
                        <Row
                            label="Indicaciones"
                            value={invitation.instructions}
                        />
                    )}
                </dl>

                {status === 'scheduled' && (
                    <p className="text-sm text-muted-foreground">
                        Todavía no empezó: en portería la aceptan desde el{' '}
                        {formatDateTime(invitation.valid_from, timezone)}.
                    </p>
                )}
            </div>
        </>
    );
}

function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="grid grid-cols-[7rem_1fr] gap-3 px-4 py-2">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="break-words whitespace-pre-line">{value}</dd>
        </div>
    );
}

VisitInvitation.layout = {
    title: 'Tu invitación',
    description: 'Para visitar un condominio',
};
