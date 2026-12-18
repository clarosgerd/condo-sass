import { Download, Share, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    canPromptInstall,
    isIos,
    isStandalone,
    onInstallChange,
    promptInstall,
} from '@/lib/pwa';

const DISMISSED = 'condo.install-dismissed';

/**
 * J3: invita a instalar la app en el teléfono. En Android con el pedido del navegador; en iPhone,
 * con los pasos de Safari. No aparece si ya está instalada o si la persona la cerró.
 */
export function InstallApp() {
    const [mode, setMode] = useState<'prompt' | 'ios' | null>(null);

    useEffect(() => {
        const update = () => {
            if (isStandalone() || localStorage.getItem(DISMISSED) === '1') {
                setMode(null);
            } else if (isIos()) {
                setMode('ios');
            } else {
                setMode(canPromptInstall() ? 'prompt' : null);
            }
        };

        update();

        return onInstallChange(update);
    }, []);

    if (mode === null) {
        return null;
    }

    const dismiss = () => {
        localStorage.setItem(DISMISSED, '1');
        setMode(null);
    };

    return (
        <div
            className="flex items-start gap-3 rounded-xl border bg-primary/5 p-4"
            data-install-app={mode}
        >
            <span className="flex size-9 shrink-0 items-center justify-center rounded-md bg-primary/10 text-primary">
                {mode === 'ios' ? (
                    <Share className="size-5" />
                ) : (
                    <Download className="size-5" />
                )}
            </span>
            <div className="flex-1 space-y-2 text-sm">
                <p className="font-medium">Instalá la app en tu teléfono</p>
                {mode === 'ios' ? (
                    <p className="text-muted-foreground">
                        En Safari, tocá Compartir y después “Agregar a inicio”.
                        Se abre como una app, directo en tu inicio.
                    </p>
                ) : (
                    <>
                        <p className="text-muted-foreground">
                            Queda en la pantalla de inicio y se abre directo en
                            tu inicio, sin buscar la página.
                        </p>
                        <Button size="sm" onClick={() => void promptInstall()}>
                            Instalar
                        </Button>
                    </>
                )}
            </div>
            <button
                type="button"
                onClick={dismiss}
                className="text-muted-foreground hover:text-foreground"
                aria-label="Cerrar"
            >
                <X className="size-4" />
            </button>
        </div>
    );
}
