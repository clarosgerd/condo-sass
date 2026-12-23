import { Head, router } from '@inertiajs/react';
import { Printer, RefreshCw } from 'lucide-react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { attendance, index, siteCode } from '@/routes/condominium/staff';
import { renew } from '@/routes/condominium/staff/site-code';

/**
 * PE3 (PER-06): el QR fijo del condominio. Se imprime y se pega en portería; el personal con cuenta lo
 * escanea con su teléfono para marcar su entrada o salida.
 */
export default function StaffSiteCode({
    condominium,
    qr,
    renewed_at,
}: {
    condominium: string;
    qr: string | null;
    renewed_at: string | null;
}) {
    const generate = () => {
        if (
            qr === null ||
            confirm('¿Renovar el QR? El impreso deja de servir.')
        ) {
            router.post(renew().url);
        }
    };

    return (
        <>
            <Head title="QR del condominio" />

            <div className="max-w-2xl space-y-6 p-4">
                <div className="print:hidden">
                    <Heading
                        title="QR para marcar asistencia"
                        description="Imprimilo y pegalo en portería. El personal con cuenta lo escanea con su teléfono para marcar entrada y salida; así se sabe que estuvo acá."
                    />
                </div>

                {qr ? (
                    <article
                        className="mx-auto w-80 space-y-3 rounded-xl border-2 p-6 text-center"
                        data-site-code
                    >
                        <p className="text-lg font-semibold">{condominium}</p>
                        <img
                            src={qr}
                            alt="QR del condominio"
                            className="mx-auto size-60"
                        />
                        <p className="text-sm">
                            Personal: escaneá este código desde «Mi asistencia»
                            para marcar tu entrada o salida.
                        </p>
                    </article>
                ) : (
                    <p className="rounded-lg border p-6 text-sm text-muted-foreground">
                        Todavía no hay QR. Generalo para que el personal pueda
                        marcar su asistencia.
                    </p>
                )}

                <div className="flex flex-wrap items-center gap-2 print:hidden">
                    {qr && (
                        <Button type="button" onClick={() => window.print()}>
                            <Printer />
                            Imprimir
                        </Button>
                    )}
                    <Button
                        type="button"
                        variant={qr ? 'outline' : 'default'}
                        onClick={generate}
                    >
                        <RefreshCw />
                        {qr ? 'Renovar' : 'Generar QR'}
                    </Button>
                    {renewed_at && (
                        <span className="text-sm text-muted-foreground">
                            Generado el {formatDateTime(renewed_at)}
                        </span>
                    )}
                </div>
            </div>
        </>
    );
}

StaffSiteCode.layout = {
    breadcrumbs: [
        { title: 'Personal', href: index() },
        { title: 'Asistencia', href: attendance() },
        { title: 'QR del condominio', href: siteCode() },
    ],
};
