import { CircleHelp } from 'lucide-react';
import { useState } from 'react';
import type { MouseEvent } from 'react';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { guides as guidesRoute } from '@/routes/help';

type Guide = {
    key: string;
    title: string;
    html: string;
    sections: { id: string; title: string }[];
};

/**
 * GU1: la guía de uso en un panel a la derecha, sin salir de la pantalla. El texto es el de
 * docs/guia-*.md (lo pasa a HTML el servidor, con el HTML crudo escapado). La administración ve las
 * tres guías en pestañas; el residente y la guardia, solo la suya.
 */
export function HelpPanel() {
    const [guides, setGuides] = useState<Guide[] | null>(null);
    const [failed, setFailed] = useState(false);
    const [active, setActive] = useState<string | null>(null);

    const load = async () => {
        if (guides !== null) {
            return;
        }

        setFailed(false);

        try {
            const response = await fetch(guidesRoute().url, {
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            const data = (await response.json()) as { guides: Guide[] };
            setGuides(data.guides);
            setActive(data.guides[0]?.key ?? null);
        } catch {
            setFailed(true);
        }
    };

    const guide = guides?.find((item) => item.key === active) ?? null;

    const scrollTo = (id: string) => {
        document
            .getElementById(id)
            ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    const show = (key: string) => {
        setActive(key);
        document
            .getElementById('guia-arriba')
            ?.scrollIntoView({ block: 'start' });
    };

    // Los links de la guía no navegan: `#guia-<clave>` cambia de pestaña y `#<id>` baja a esa parte.
    const followLink = (event: MouseEvent<HTMLDivElement>) => {
        const link = (event.target as HTMLElement).closest('a');
        const href = link?.getAttribute('href') ?? '';

        if (!href.startsWith('#')) {
            return;
        }

        event.preventDefault();
        const key = href.replace('#guia-', '');

        if (
            href.startsWith('#guia-') &&
            guides?.some((item) => item.key === key)
        ) {
            show(key);
        } else if (!href.startsWith('#guia-')) {
            scrollTo(href.slice(1));
        }
    };

    return (
        <Sheet onOpenChange={(open) => open && void load()}>
            <SheetTrigger asChild>
                <Button variant="ghost" size="sm" className="gap-1.5">
                    <CircleHelp className="size-4" />
                    <span className="sr-only sm:not-sr-only">Ayuda</span>
                </Button>
            </SheetTrigger>
            <SheetContent className="w-full gap-0 sm:max-w-xl">
                <SheetHeader className="border-b pr-10">
                    <SheetTitle>{guide?.title ?? 'Ayuda'}</SheetTitle>
                    <SheetDescription>
                        Cómo usar el sistema, paso a paso.
                    </SheetDescription>
                    {guides !== null && guides.length > 1 && (
                        <div className="mt-2 flex flex-wrap gap-1">
                            {guides.map((item) => (
                                <Button
                                    key={item.key}
                                    size="sm"
                                    variant={
                                        item.key === active
                                            ? 'secondary'
                                            : 'ghost'
                                    }
                                    onClick={() => show(item.key)}
                                >
                                    {tabLabel(item.key)}
                                </Button>
                            ))}
                        </div>
                    )}
                </SheetHeader>

                <div className="flex-1 overflow-y-auto p-4">
                    <div id="guia-arriba" />
                    {failed && (
                        <p className="text-sm text-destructive">
                            No se pudo abrir la guía. Cerrá el panel y probá de
                            nuevo.
                        </p>
                    )}
                    {!failed && guides === null && (
                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <Spinner /> Abriendo la guía…
                        </div>
                    )}
                    {guides !== null && guide === null && (
                        <p className="text-sm text-muted-foreground">
                            Todavía no hay una guía para tu rol.
                        </p>
                    )}
                    {guide !== null && (
                        <>
                            {guide.sections.length > 1 && (
                                <details
                                    key={guide.key}
                                    className="mb-6 rounded-md border p-3"
                                    open={guide.sections.length <= 10}
                                >
                                    <summary className="cursor-pointer text-sm font-medium">
                                        En esta guía ({guide.sections.length}{' '}
                                        partes)
                                    </summary>
                                    <ul className="mt-2 grid gap-1 text-sm">
                                        {guide.sections.map((section) => (
                                            <li key={section.id}>
                                                <button
                                                    type="button"
                                                    className="text-left text-muted-foreground hover:text-foreground hover:underline"
                                                    onClick={() =>
                                                        scrollTo(section.id)
                                                    }
                                                >
                                                    {section.title}
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                </details>
                            )}
                            <div
                                className={guideStyles}
                                onClick={followLink}
                                // El servidor escapa el HTML crudo del Markdown (UserGuides).
                                dangerouslySetInnerHTML={{ __html: guide.html }}
                            />
                        </>
                    )}
                </div>
            </SheetContent>
        </Sheet>
    );
}

function tabLabel(key: string): string {
    return (
        {
            administradora: 'Administración',
            residentes: 'Residentes',
            porteria: 'Portería',
        }[key] ?? key
    );
}

const guideStyles = cn(
    'text-sm leading-relaxed',
    '[&_h2]:mt-8 [&_h2]:mb-3 [&_h2]:scroll-mt-4 [&_h2]:text-base [&_h2]:font-semibold',
    '[&_h3]:mt-6 [&_h3]:mb-2 [&_h3]:scroll-mt-4 [&_h3]:font-semibold',
    '[&_li]:my-1 [&_ol]:my-3 [&_ol]:list-decimal [&_ol]:pl-5 [&_p]:my-3 [&_ul]:my-3 [&_ul]:list-disc [&_ul]:pl-5',
    '[&_a]:text-primary [&_a]:underline [&_strong]:font-semibold',
    '[&_code]:rounded [&_code]:bg-muted [&_code]:px-1 [&_code]:text-xs',
    '[&_table]:my-4 [&_table]:block [&_table]:border-collapse [&_table]:overflow-x-auto [&_table]:text-xs',
    '[&_td]:border [&_td]:p-2 [&_th]:border [&_th]:bg-muted [&_th]:p-2 [&_th]:text-left',
    '[&_blockquote]:border-l-2 [&_blockquote]:pl-3 [&_blockquote]:text-muted-foreground',
);
