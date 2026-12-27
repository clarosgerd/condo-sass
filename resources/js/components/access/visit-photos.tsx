import { router } from '@inertiajs/react';
import { Camera, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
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
import { cn } from '@/lib/utils';
import {
    destroy as destroyPhoto,
    store as storePhoto,
} from '@/routes/condominium/access/visits/photos';

/** Hasta dos por visita (App\Modules\Access\Support\VisitPhotos::MAX_PER_VISIT). */
const MAX_PHOTOS = 2;

export type VisitPhoto = {
    id: number;
    kind: string;
    kind_label: string;
    url: string;
};

/**
 * FV1 (ACC-16): las fotos de una visita (visitante, documento o placa), en portería y en la bitácora.
 * Son opcionales y se borran solas al pasar el plazo del condominio. photos null: quien mira no
 * puede verlas, y no se muestra nada.
 */
export function VisitPhotos({
    visit,
    kinds,
    className,
}: {
    visit: {
        id: number;
        name: string | null;
        document: string | null;
        photos?: VisitPhoto[] | null;
    };
    kinds: { value: string | number; label: string }[];
    className?: string;
}) {
    const [open, setOpen] = useState(false);
    const [kind, setKind] = useState(String(kinds[0]?.value ?? 'person'));
    const [file, setFile] = useState<File | null>(null);
    const [error, setError] = useState<string | undefined>();
    const [processing, setProcessing] = useState(false);

    if (!visit.photos) {
        return null;
    }

    const photos = visit.photos;
    const who = visit.name ?? visit.document ?? '';
    const full = photos.length >= MAX_PHOTOS;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (file === null) {
            setError('Elegí o sacá una foto.');

            return;
        }

        router.post(
            storePhoto(visit.id).url,
            { photo: file, kind },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => {
                    setFile(null);
                    setError(undefined);
                },
                onError: (errors) => setError(errors.photo ?? errors.kind),
            },
        );
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                setError(undefined);
            }}
        >
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className={cn(
                        'relative shrink-0 text-muted-foreground',
                        className,
                    )}
                    aria-label={`Fotos de ${who}`}
                >
                    <Camera />
                    {photos.length > 0 && (
                        <span className="absolute top-1 right-1 rounded-full bg-primary px-1 text-[10px] leading-4 text-primary-foreground">
                            {photos.length}
                        </span>
                    )}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Fotos de la visita</DialogTitle>
                    <DialogDescription>
                        {who}. Son opcionales, hasta {MAX_PHOTOS}, y se borran
                        solas pasado el plazo del condominio.
                    </DialogDescription>
                </DialogHeader>

                {photos.length > 0 && (
                    <ul className="grid grid-cols-2 gap-3">
                        {photos.map((photo) => (
                            <li key={photo.id} className="space-y-1">
                                <a
                                    href={photo.url}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <img
                                        src={photo.url}
                                        alt={`${photo.kind_label} de ${who}`}
                                        className="aspect-square w-full rounded-md border object-cover"
                                    />
                                </a>
                                <div className="flex items-center justify-between text-sm">
                                    <span>{photo.kind_label}</span>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Borrar la foto (${photo.kind_label})`}
                                        onClick={() => {
                                            if (confirm('¿Borrar esta foto?')) {
                                                router.delete(
                                                    destroyPhoto({
                                                        visit: visit.id,
                                                        photo: photo.id,
                                                    }).url,
                                                    { preserveScroll: true },
                                                );
                                            }
                                        }}
                                    >
                                        <Trash2 />
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                {full ? (
                    <p className="text-sm text-muted-foreground">
                        Ya tiene {MAX_PHOTOS} fotos. Borrá una para sacar otra.
                    </p>
                ) : (
                    <form
                        onSubmit={submit}
                        className="space-y-4"
                        data-form="visit-photo"
                    >
                        <Field id={`photo-kind-${visit.id}`} label="De qué es">
                            <NativeSelect
                                id={`photo-kind-${visit.id}`}
                                value={kind}
                                onChange={(event) =>
                                    setKind(event.target.value)
                                }
                            >
                                {kinds.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field id={`photo-file-${visit.id}`} label="Foto">
                            <Input
                                id={`photo-file-${visit.id}`}
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                capture="environment"
                                onChange={(event) =>
                                    setFile(event.target.files?.[0] ?? null)
                                }
                            />
                        </Field>
                        <InputError message={error} />
                        <Button
                            type="submit"
                            className="h-11 w-full"
                            disabled={processing}
                        >
                            Guardar foto
                        </Button>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}
