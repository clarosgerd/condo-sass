import { ScanLine } from 'lucide-react';
import type { FormEvent } from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Field } from '@/components/tenancy/field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { invitation as lookup } from '@/routes/condominium/access/visits';

export type PresentedInvitation = {
    code: string;
    name: string;
    type: string;
    document: string | null;
    plate: string | null;
    unit_id: number;
    unit: string | null;
    host: string;
    instructions: string | null;
    max_uses: number;
    uses: number;
    valid_until: string;
};

export type LookupResult =
    | { invitation: PresentedInvitation }
    | { error: string };

/**
 * Busca la invitación por lo que leyó la cámara o por el código escrito. Sin conexión devuelve null y
 * la busca quien sepa hacerlo sin red (Z4).
 */
async function findInvitation(presented: string): Promise<LookupResult | null> {
    if (!navigator.onLine) {
        return null;
    }

    const token = document.cookie
        .split('; ')
        .find((cookie) => cookie.startsWith('XSRF-TOKEN='))
        ?.slice('XSRF-TOKEN='.length);

    try {
        const response = await fetch(lookup().url, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
            },
            body: JSON.stringify({ invitation: presented }),
        });
        const body = (await response.json().catch(() => null)) as {
            invitation?: PresentedInvitation;
            errors?: { invitation?: string[] };
        } | null;

        if (response.ok && body?.invitation) {
            return { invitation: body.invitation };
        }

        if (response.status === 429) {
            return { error: 'Demasiados intentos. Esperá un minuto.' };
        }

        if (response.status === 401 || response.status === 419) {
            return { error: 'La sesión venció. Volvé a cargar la página.' };
        }

        return {
            error:
                body?.errors?.invitation?.[0] ??
                'No pudimos buscar la invitación. Probá de nuevo.',
        };
    } catch {
        return null;
    }
}

/**
 * O1 (ACC-10): lee la invitación con la cámara o por el código. No registra nada: entrega los datos
 * para completar el formulario y el guardia confirma.
 */
export function InvitationScanner({
    onFound,
    offlineLookup,
}: {
    onFound: (invitation: PresentedInvitation) => void;
    /** Z4: cómo buscarla sin conexión (con la lista del día del teléfono). */
    offlineLookup?: (presented: string) => Promise<LookupResult>;
}) {
    const [open, setOpen] = useState(false);
    const [code, setCode] = useState('');
    const [error, setError] = useState<string>();
    const [searching, setSearching] = useState(false);
    const busy = useRef(false);
    const rejected = useRef<string | null>(null);

    const search = useCallback(
        async (presented: string) => {
            // La cámara ve el mismo QR muchas veces por segundo: uno a la vez, y no insiste con el
            // que ya se rechazó.
            if (busy.current || rejected.current === presented) {
                return;
            }

            busy.current = true;
            setSearching(true);
            const result =
                (await findInvitation(presented)) ??
                (offlineLookup
                    ? await offlineLookup(presented)
                    : { error: 'Sin conexión. Registrá el ingreso a mano.' });
            busy.current = false;
            setSearching(false);

            if ('invitation' in result) {
                setOpen(false);
                onFound(result.invitation);
            } else {
                rejected.current = presented;
                setError(result.error);
            }
        },
        [onFound, offlineLookup],
    );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        // El diálogo cuelga del formulario de ingreso: sin esto también lo enviaría.
        event.stopPropagation();
        rejected.current = null;
        void search(code);
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                setCode('');
                setError(undefined);
                rejected.current = null;
            }}
        >
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    className="h-12 w-full text-base"
                >
                    <ScanLine className="size-5" />
                    Tiene invitación
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Leer la invitación</DialogTitle>
                    <DialogDescription>
                        Apuntá al QR o escribí el código de 8 caracteres.
                    </DialogDescription>
                </DialogHeader>

                <Camera onRead={search} />

                <InputError message={error} />

                <form
                    onSubmit={submit}
                    className="space-y-4"
                    data-form="invitation"
                >
                    <Field id="invitation-code" label="Código">
                        <Input
                            id="invitation-code"
                            value={code}
                            onChange={(event) => setCode(event.target.value)}
                            placeholder="ABCD-2345"
                            autoComplete="off"
                            autoCapitalize="characters"
                            maxLength={12}
                            required
                            className="h-12 font-mono text-lg tracking-widest uppercase placeholder:normal-case"
                        />
                    </Field>
                    <Button
                        type="submit"
                        disabled={searching}
                        className="h-12 w-full text-base"
                    >
                        {searching ? 'Buscando…' : 'Buscar'}
                    </Button>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Cada cuánto se busca un QR en la imagen y a qué ancho: alcanza y no calienta el teléfono. */
const READ_EVERY_MS = 200;
const READ_WIDTH = 640;

/** La cámara trasera leyendo QR. También la usa la asistencia del personal (PE3). */
export function Camera({ onRead }: { onRead: (text: string) => void }) {
    const video = useRef<HTMLVideoElement>(null);
    // Sin HTTPS el navegador no da la cámara: queda el código.
    const [problem, setProblem] = useState<string | null>(() =>
        typeof navigator.mediaDevices?.getUserMedia === 'function'
            ? null
            : 'La cámara necesita una conexión segura (HTTPS). Usá el código.',
    );

    useEffect(() => {
        if (typeof navigator.mediaDevices?.getUserMedia !== 'function') {
            return;
        }

        let stopped = false;
        let stream: MediaStream | null = null;
        let timer: number | undefined;

        const start = async () => {
            try {
                const [{ default: jsQR }, media] = await Promise.all([
                    import('jsqr'),
                    navigator.mediaDevices.getUserMedia({
                        video: { facingMode: 'environment' },
                        audio: false,
                    }),
                ]);
                stream = media;

                if (stopped || !video.current) {
                    media.getTracks().forEach((track) => track.stop());

                    return;
                }

                video.current.srcObject = media;
                await video.current.play();

                const canvas = document.createElement('canvas');
                const context = canvas.getContext('2d', {
                    willReadFrequently: true,
                });

                timer = window.setInterval(() => {
                    const source = video.current;

                    if (!source || !context || source.videoWidth === 0) {
                        return;
                    }

                    canvas.width = Math.min(READ_WIDTH, source.videoWidth);
                    canvas.height = Math.round(
                        (source.videoHeight * canvas.width) / source.videoWidth,
                    );
                    context.drawImage(
                        source,
                        0,
                        0,
                        canvas.width,
                        canvas.height,
                    );
                    const image = context.getImageData(
                        0,
                        0,
                        canvas.width,
                        canvas.height,
                    );
                    const text = jsQR(image.data, image.width, image.height, {
                        inversionAttempts: 'dontInvert',
                    })?.data;

                    if (text) {
                        onRead(text);
                    }
                }, READ_EVERY_MS);
            } catch (failure) {
                if (!stopped) {
                    setProblem(
                        failure instanceof DOMException &&
                            failure.name === 'NotAllowedError'
                            ? 'Falta el permiso de la cámara. Dalo en el navegador o usá el código.'
                            : 'No pudimos abrir la cámara. Usá el código.',
                    );
                }
            }
        };

        void start();

        return () => {
            stopped = true;
            window.clearInterval(timer);
            stream?.getTracks().forEach((track) => track.stop());
        };
    }, [onRead]);

    if (problem) {
        return (
            <p className="rounded-md border p-3 text-sm text-muted-foreground">
                {problem}
            </p>
        );
    }

    return (
        <video
            ref={video}
            playsInline
            muted
            className="aspect-square w-full rounded-md bg-black object-cover"
        />
    );
}
