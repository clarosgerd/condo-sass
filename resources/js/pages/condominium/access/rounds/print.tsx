import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';

type Checkpoint = {
    id: number;
    name: string;
    hint: string | null;
    qr: string;
};

/**
 * RD1 (ACC-17): un cartel por punto activo, con su QR, para imprimir y pegar en cada lugar.
 */
export default function RoundsPrint({
    condominium,
    checkpoints,
}: {
    condominium: string;
    checkpoints: Checkpoint[];
}) {
    return (
        <>
            <Head title="QR de los puntos de ronda" />

            <div className="space-y-4 p-4">
                <div className="flex items-center justify-between gap-4 print:hidden">
                    <p className="text-sm text-muted-foreground">
                        Un cartel por punto. Pegalo donde pasa el guardia, a la
                        vista y a resguardo de la lluvia.
                    </p>
                    <Button onClick={() => window.print()}>
                        <Printer />
                        Imprimir
                    </Button>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 print:grid-cols-2">
                    {checkpoints.map((point) => (
                        <article
                            key={point.id}
                            className="flex break-inside-avoid flex-col items-center gap-2 rounded-lg border p-6 text-center"
                        >
                            <p className="text-xs text-muted-foreground uppercase">
                                {condominium} · punto de ronda
                            </p>
                            <h2 className="text-xl font-semibold">
                                {point.name}
                            </h2>
                            <img
                                src={point.qr}
                                alt={`QR de ${point.name}`}
                                className="size-56"
                            />
                            {point.hint && (
                                <p className="text-sm text-muted-foreground">
                                    {point.hint}
                                </p>
                            )}
                        </article>
                    ))}
                </div>
            </div>
        </>
    );
}
