import { Head, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useEffect } from 'react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime, formatNumber } from '@/lib/format';
import { download, index } from '@/routes/condominium/exports';
import type { ExportItem } from '@/types';

/** J1: mientras haya alguna preparándose, se vuelve a consultar. */
const POLL_MS = 5000;

export default function ExportsIndex({
    exports,
    keep_days,
}: {
    exports: ExportItem[];
    keep_days: number;
}) {
    const { tenant } = useTenant();
    const pending = exports.some((item) => item.status === 'pending');

    useEffect(() => {
        if (!pending) {
            return;
        }

        const timer = setInterval(
            () => router.reload({ only: ['exports'] }),
            POLL_MS,
        );

        return () => clearInterval(timer);
    }, [pending]);

    return (
        <>
            <Head title="Exportaciones" />

            <div className="max-w-4xl space-y-6 p-4">
                <Heading
                    title="Exportaciones"
                    description={`Los listados grandes se preparan aparte y te avisamos por correo. Acá están los tuyos de los últimos ${keep_days} días.`}
                />

                {exports.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Todavía no pediste exportaciones grandes. Las chicas se
                        bajan en el momento desde cada listado.
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {exports.map((item) => (
                            <li
                                key={item.id}
                                className="flex items-center justify-between gap-4 px-4 py-3"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium">
                                        {item.title}{' '}
                                        <span className="text-sm font-normal text-muted-foreground">
                                            · {item.format_label}
                                        </span>
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Pedida el{' '}
                                        {item.created_at
                                            ? formatDateTime(
                                                  item.created_at,
                                                  tenant?.timezone,
                                              )
                                            : '—'}
                                        {item.rows !== null &&
                                            ` · ${formatNumber(item.rows)} filas`}
                                    </p>
                                </div>
                                {item.status === 'done' ? (
                                    <Button variant="outline" size="sm" asChild>
                                        <a href={download(item.id).url}>
                                            <Download />
                                            Bajar
                                        </a>
                                    </Button>
                                ) : (
                                    <Badge
                                        variant={
                                            item.status === 'failed'
                                                ? 'destructive'
                                                : 'secondary'
                                        }
                                    >
                                        {item.status_label}
                                    </Badge>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

ExportsIndex.layout = {
    breadcrumbs: [{ title: 'Exportaciones', href: index() }],
};
