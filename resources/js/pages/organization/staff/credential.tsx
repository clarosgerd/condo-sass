import { Head } from '@inertiajs/react';
import { Printer, UserRound } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/format';
import { show, start } from '@/routes/organization/staff';
import { show as credential } from '@/routes/organization/staff/credential';

type Member = {
    id: number;
    name: string;
    document_number: string | null;
    position_label: string;
    photo_url: string | null;
};

/** PE3 (PER-05): la credencial para imprimir. Portería escanea el QR para marcar entrada y salida. */
export default function StaffCredential({
    organization,
    member,
    qr,
    issued_at,
}: {
    organization: { id: number; name: string };
    member: Member;
    qr: string;
    issued_at: string | null;
}) {
    return (
        <>
            <Head title={`Credencial de ${member.name}`} />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
                    <p className="text-sm text-muted-foreground">
                        Imprimila y plastificala. Si se pierde, renovala desde
                        la ficha: la anterior deja de servir.
                    </p>
                    <Button type="button" onClick={() => window.print()}>
                        <Printer />
                        Imprimir
                    </Button>
                </div>

                <article
                    className="mx-auto w-72 space-y-3 rounded-xl border-2 p-4 text-center"
                    data-credential-card
                >
                    <p className="text-xs font-semibold tracking-wide uppercase">
                        {organization.name}
                    </p>
                    {member.photo_url ? (
                        <img
                            src={member.photo_url}
                            alt={`Foto de ${member.name}`}
                            className="mx-auto size-24 rounded-full object-cover"
                        />
                    ) : (
                        <span className="mx-auto flex size-24 items-center justify-center rounded-full bg-muted text-muted-foreground">
                            <UserRound />
                        </span>
                    )}
                    <div>
                        <p className="text-lg font-semibold">{member.name}</p>
                        <p className="text-sm">{member.position_label}</p>
                        {member.document_number && (
                            <p className="text-sm text-muted-foreground">
                                CI {member.document_number}
                            </p>
                        )}
                    </div>
                    <img
                        src={qr}
                        alt="QR de la credencial"
                        className="mx-auto size-48"
                    />
                    {issued_at && (
                        <p className="text-xs text-muted-foreground">
                            Emitida el {formatDate(issued_at)}
                        </p>
                    )}
                </article>
            </div>
        </>
    );
}

StaffCredential.layout = (props: {
    member: Member;
    organization: { id: number };
}) => ({
    breadcrumbs: [
        { title: 'Personal', href: start() },
        {
            title: props.member.name,
            href: show([props.organization.id, props.member.id]),
        },
        {
            title: 'Credencial',
            href: credential([props.organization.id, props.member.id]),
        },
    ],
});
