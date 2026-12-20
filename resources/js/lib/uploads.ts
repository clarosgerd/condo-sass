import { router } from '@inertiajs/react';
import type { FileLimits } from '@/types';

/** Por qué no se pueden subir esos archivos, o null si se puede. free: cuántos entran todavía. */
export function filesProblem(
    files: File[],
    limits: FileLimits,
    free: number,
): string | null {
    const heavy = files.find((file) => file.size > limits.max_kb * 1024);

    if (heavy) {
        return `${heavy.name} pesa más de ${Math.round(limits.max_kb / 1024)} MB.`;
    }

    if (files.length > free) {
        return free === 1
            ? 'Queda lugar para un solo archivo.'
            : `Queda lugar para ${free} archivos.`;
    }

    return null;
}

/** Sube los archivos de a uno: varios juntos pasarían el límite del servidor. Se detiene si uno falla. */
export function uploadFiles(
    url: string,
    [file, ...rest]: File[],
    onError: (message: string) => void,
    onDone: () => void = () => {},
): void {
    if (!file) {
        onDone();

        return;
    }

    let saved = false;

    router.post(
        url,
        { file },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                saved = true;
            },
            onError: (errors) =>
                onError(`${file.name}: ${Object.values(errors)[0]}`),
            onFinish: () =>
                saved ? uploadFiles(url, rest, onError, onDone) : onDone(),
        },
    );
}

/** El atributo accept de un input, a partir de "jpg,png,pdf". */
export function acceptOf(mimes: string): string {
    return mimes
        .split(',')
        .map((type) => `.${type}`)
        .join(',');
}
