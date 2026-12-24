import { Download, FileSpreadsheet, FileText } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { create } from '@/routes/condominium/exports';

/**
 * J1: exporta el listado a Excel o PDF con los filtros, la búsqueda y el orden que se ven
 * (App\Shared\Export). Es un enlace común: el archivo se baja, o si es grande el servidor lo manda
 * a la cola y vuelve a la página con un aviso. Con `url`, el enlace es otro (por ejemplo un reporte
 * de la administradora, fuera del condominio) y recibe el formato y los filtros.
 */
export function ExportMenu({
    type,
    filters,
    url,
}: {
    type?: string;
    filters: Record<string, string | number | null>;
    url?: (query: Record<string, string | number>) => string;
}) {
    const href = (format: 'xlsx' | 'pdf') => {
        const query: Record<string, string | number> = { format };

        for (const [key, value] of Object.entries(filters)) {
            if (value !== null && value !== '' && key !== 'per_page') {
                query[key] = value;
            }
        }

        return url ? url(query) : create.url({ type: type ?? '' }, { query });
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" aria-label="Exportar">
                    <Download />
                    Exportar
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuItem asChild>
                    <a href={href('xlsx')} data-export="xlsx">
                        <FileSpreadsheet />
                        Excel
                    </a>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <a href={href('pdf')} data-export="pdf">
                        <FileText />
                        PDF
                    </a>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
