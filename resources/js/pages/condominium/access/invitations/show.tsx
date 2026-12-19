import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime, formatNumber } from '@/lib/format';
import { destroy, index } from '@/routes/condominium/access/invitations';

type Invitation = {
    id: number;
    name: string;
    type_label: string;
    unit: string | null;
    document: string | null;
    plate: string | null;
    instructions: string | null;
    valid_from: string;
    valid_until: string;
    max_uses: number;
    uses: number;
    status_label: string;
    is_open: boolean;
};

/**
 * N1 y N2 (ACC-09): la invitación del residente, con el QR para compartir.
 */
export default function MyVisit({
    invitation,
    condominium,
    share,
}: {
    invitation: Invitation;
    condominium: string;
    share: { url: string; code: string; qr: string } | null;
}) {
    const { timezone, UnitLabel } = useTenant();
    const details = [
        ['Tipo', invitation.type_label],
        [UnitLabel, invitation.unit],
        ['Desde', formatDateTime(invitation.valid_from, timezone)],
        ['Hasta', formatDateTime(invitation.valid_until, timezone)],
        [
            'Ingresos',
            `${formatNumber(invitation.uses)} de ${formatNumber(invitation.max_uses)}`,
        ],
        ['CI', invitation.document],
        ['Placa', invitation.plate],
        ['Indicaciones', invitation.instructions],
    ].filter(([, value]) => value);

    return (
        <>
            <Head title={invitation.name} />

            <div className="max-w-xl space-y-6 p-4">
                <div className="flex items-start justify-between gap-3">
                    <Heading title={invitation.name} />
                    <Badge
                        variant={invitation.is_open ? 'default' : 'outline'}
                        className="shrink-0"
                    >
                        {invitation.status_label}
                    </Badge>
                </div>

                {share === null ? (
                    <p className="rounded-lg border p-4 text-sm text-muted-foreground">
                        Esta invitación ya no sirve en portería. Si esperás de
                        nuevo a esta visita, creá otra.
                    </p>
                ) : (
                    <SharePanel
                        share={share}
                        message={`Te invité a ${condominium}${invitation.unit ? ` (${invitation.unit})` : ''}. Mostrá este QR en portería: ${share.url}`}
                    />
                )}

                <dl className="divide-y rounded-lg border text-sm">
                    {details.map(([label, value]) => (
                        <div
                            key={label}
                            className="grid grid-cols-[8rem_1fr] gap-3 px-4 py-2"
                        >
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd className="break-words whitespace-pre-line">
                                {value}
                            </dd>
                        </div>
                    ))}
                </dl>

                {invitation.is_open && <RevokeDialog invitation={invitation} />}
            </div>
        </>
    );
}

function SharePanel({
    share,
    message,
}: {
    share: { url: string; code: string; qr: string };
    message: string;
}) {
    const [, copy] = useClipboard();

    const copyLink = async () => {
        if (await copy(share.url)) {
            toast.success('Enlace copiado.');
        } else {
            // Sin HTTPS el navegador no deja copiar: queda el enlace a la vista.
            toast.info('Copiá el enlace del recuadro.');
        }
    };

    return (
        <section className="space-y-4 rounded-lg border p-4">
            <div className="flex flex-col items-center gap-2">
                {/* Fondo blanco también en modo oscuro: si no, la cámara no lo lee. */}
                <img
                    src={share.qr}
                    alt="QR de la invitación"
                    className="size-64 rounded-md bg-white p-2"
                />
                <p className="text-sm text-muted-foreground">
                    Código para portería
                </p>
                <p className="font-mono text-2xl font-semibold tracking-widest">
                    {share.code}
                </p>
            </div>
            <div className="grid gap-2 sm:grid-cols-2">
                <Button asChild>
                    <a
                        href={`https://wa.me/?text=${encodeURIComponent(message)}`}
                        target="_blank"
                        rel="noreferrer"
                    >
                        Compartir por WhatsApp
                    </a>
                </Button>
                <Button variant="outline" onClick={() => void copyLink()}>
                    Copiar enlace
                </Button>
            </div>
            <Input
                readOnly
                value={share.url}
                aria-label="Enlace de la invitación"
                onFocus={(event) => event.target.select()}
            />
            <p className="text-xs text-muted-foreground">
                Quien tenga el enlace puede entrar: compartilo solo con tu
                visita.
            </p>
        </section>
    );
}

function RevokeDialog({ invitation }: { invitation: Invitation }) {
    const [processing, setProcessing] = useState(false);

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="outline">Anular invitación</Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>¿Anular esta invitación?</DialogTitle>
                    <DialogDescription>
                        El QR y el código dejan de servir en portería. Avisale a{' '}
                        {invitation.name}: el sistema no le escribe.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline">Volver</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        disabled={processing}
                        onClick={() =>
                            router.delete(destroy(invitation.id).url, {
                                onStart: () => setProcessing(true),
                                onFinish: () => setProcessing(false),
                            })
                        }
                    >
                        Anular
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

MyVisit.layout = {
    breadcrumbs: [
        { title: 'Mis visitas', href: index() },
        { title: 'Invitación', href: index() },
    ],
};
