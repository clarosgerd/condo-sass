import { Download } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { ImportRowError } from '@/types';

/** C5/E2: filas que no se importaron, con el enlace al Excel para corregirlas. */
export function ImportErrors({
    errors,
    failed,
    reportUrl,
    codeLabel = 'Código',
}: {
    errors: ImportRowError[];
    failed: number;
    reportUrl: string | null;
    /** EG2: encabezado de la columna que identifica la fila (en egresos, el detalle). */
    codeLabel?: string;
}) {
    return (
        <div className="space-y-3">
            {reportUrl && (
                <Button variant="outline" size="sm" asChild>
                    <a href={reportUrl}>
                        <Download />
                        Bajar filas con error
                    </a>
                </Button>
            )}
            <div className="overflow-x-auto rounded-lg border">
                <table className="w-full text-sm">
                    <thead className="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th className="px-4 py-2 font-medium">Fila</th>
                            <th className="px-4 py-2 font-medium">
                                {codeLabel}
                            </th>
                            <th className="px-4 py-2 font-medium">Motivo</th>
                        </tr>
                    </thead>
                    <tbody>
                        {errors.map((error) => (
                            <tr key={error.row} className="border-t align-top">
                                <td className="px-4 py-2">{error.row}</td>
                                <td className="px-4 py-2">
                                    {error.code ?? '—'}
                                </td>
                                <td className="px-4 py-2">
                                    {error.messages.join(' ')}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {failed > errors.length && (
                <p className="text-xs text-muted-foreground">
                    Se muestran las primeras {errors.length}; el resto está en
                    el Excel.
                </p>
            )}
        </div>
    );
}
