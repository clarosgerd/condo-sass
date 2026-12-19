import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { disablePush, enablePush, isPushOn, pushSupport } from '@/lib/push';
import type { PushSupport, WebPushConfig } from '@/lib/push';
import { isIos, isStandalone } from '@/lib/pwa';

const HINTS: Record<Exclude<PushSupport, 'ok'>, string> = {
    insecure:
        'Los avisos en el dispositivo solo funcionan si la página se abre con una dirección segura (https).',
    install:
        'En iPhone y iPad, primero agregá la página a la pantalla de inicio (Compartir → Agregar a inicio) y abrila desde ahí.',
    none: 'Este navegador no admite avisos. Probá con Chrome, Edge o Firefox actualizados.',
};

/** Push web: activar los avisos en el dispositivo que se está usando. */
export function PushDevice({ config }: { config: WebPushConfig }) {
    const userId = usePage().props.auth.user.id;
    const [support, setSupport] = useState<PushSupport | null>(null);
    const [on, setOn] = useState(false);
    const [denied, setDenied] = useState(false);
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        const found = pushSupport(isIos(), isStandalone());
        setSupport(found);

        if (found === 'ok') {
            setOn(isPushOn(userId));
            setDenied(Notification.permission === 'denied');
        }
    }, [userId]);

    if (support === null) {
        return null;
    }

    const toggle = async () => {
        setBusy(true);

        try {
            if (on) {
                await disablePush();
                setOn(false);
                toast.success('Este dispositivo ya no recibe avisos.');
            } else if (await enablePush(config, userId)) {
                setOn(true);
                toast.success('Listo: los avisos van a llegar acá.');
            } else {
                setDenied(Notification.permission === 'denied');
            }
        } catch {
            toast.error(
                'No pudimos cambiar los avisos de este dispositivo. Probá de nuevo en un momento.',
            );
        } finally {
            setBusy(false);
        }
    };

    const hint =
        support !== 'ok'
            ? HINTS[support]
            : denied
              ? 'Bloqueaste los avisos de este sitio. Para activarlos, permití las notificaciones en la configuración del navegador y volvé a cargar la página.'
              : on
                ? 'Este dispositivo recibe los avisos marcados en la columna Push, aunque la página esté cerrada. Al cerrar sesión deja de recibirlos.'
                : 'Recibí los avisos en este dispositivo, aunque la página esté cerrada. Activalo en cada teléfono o computadora que uses.';

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-md border p-3 text-sm">
            <div className="min-w-0 flex-1 basis-60">
                <div className="font-medium">Avisos en este dispositivo</div>
                <p className="text-muted-foreground">{hint}</p>
            </div>
            {support === 'ok' && !denied && (
                <Button
                    type="button"
                    variant={on ? 'outline' : 'default'}
                    disabled={busy}
                    onClick={() => void toggle()}
                >
                    {on ? 'Desactivar' : 'Activar avisos'}
                </Button>
            )}
        </div>
    );
}
