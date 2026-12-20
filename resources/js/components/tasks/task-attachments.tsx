import { router } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { formatFileSize } from '@/lib/format';
import { destroy, show, store } from '@/routes/condominium/tasks/attachments';
import type { TaskAttachment } from '@/types';

/** S1 (TAR-04): los archivos de la tarea. Se suben de a uno, aunque se elijan varios juntos. */
export function TaskAttachments({
    taskId,
    attachments,
    limits,
    canAttach,
}: {
    taskId: number;
    attachments: TaskAttachment[];
    limits: { files: number; mimes: string; max_kb: number };
    canAttach: boolean;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const maxMb = Math.round(limits.max_kb / 1024);
    const free = limits.files - attachments.length;

    const upload = ([file, ...rest]: File[]) => {
        if (!file) {
            setUploading(false);

            return;
        }

        let saved = false;

        router.post(
            store(taskId).url,
            { file },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    saved = true;
                },
                onError: (errors) =>
                    setError(`${file.name}: ${Object.values(errors)[0]}`),
                onFinish: () => (saved ? upload(rest) : setUploading(false)),
            },
        );
    };

    const choose = (files: File[]) => {
        if (files.length === 0) {
            return;
        }

        const heavy = files.find((file) => file.size > limits.max_kb * 1024);

        if (heavy) {
            setError(`${heavy.name} pesa más de ${maxMb} MB.`);

            return;
        }

        if (files.length > free) {
            setError(
                free === 1
                    ? 'Queda lugar para un solo archivo.'
                    : `Queda lugar para ${free} archivos.`,
            );

            return;
        }

        setError(null);
        setUploading(true);
        upload(files);
    };

    if (attachments.length === 0 && !canAttach) {
        return null;
    }

    return (
        <section className="space-y-3 text-sm">
            <h2 className="font-medium">
                Archivos{' '}
                <span className="font-normal text-muted-foreground tabular-nums">
                    {attachments.length} de {limits.files}
                </span>
            </h2>

            {attachments.length > 0 && (
                <ul className="grid gap-3 sm:grid-cols-2">
                    {attachments.map((attachment) => {
                        const url = show([taskId, attachment.id]).url;

                        return (
                            <li
                                key={attachment.id}
                                className="flex items-center gap-3 rounded-lg border p-2"
                            >
                                <a
                                    href={url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="flex min-w-0 flex-1 items-center gap-3 hover:underline"
                                >
                                    {attachment.is_image ? (
                                        <img
                                            src={url}
                                            alt=""
                                            loading="lazy"
                                            className="size-14 shrink-0 rounded-md object-cover"
                                        />
                                    ) : (
                                        <span className="flex size-14 shrink-0 items-center justify-center rounded-md bg-muted">
                                            <FileText
                                                className="size-6 text-muted-foreground"
                                                aria-hidden
                                            />
                                        </span>
                                    )}
                                    <span className="min-w-0">
                                        <span className="block truncate font-medium">
                                            {attachment.file_name}
                                        </span>
                                        <span className="block truncate text-muted-foreground">
                                            {formatFileSize(
                                                attachment.file_size,
                                            )}
                                            {attachment.user &&
                                                ` · ${attachment.user}`}
                                        </span>
                                    </span>
                                </a>
                                {attachment.can_delete && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        aria-label={`Borrar ${attachment.file_name}`}
                                        onClick={() => {
                                            if (
                                                confirm(
                                                    `¿Borrar ${attachment.file_name}?`,
                                                )
                                            ) {
                                                router.delete(
                                                    destroy([
                                                        taskId,
                                                        attachment.id,
                                                    ]).url,
                                                    { preserveScroll: true },
                                                );
                                            }
                                        }}
                                    >
                                        Borrar
                                    </Button>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}

            {canAttach && free > 0 && (
                <div className="space-y-2">
                    <input
                        ref={input}
                        type="file"
                        multiple
                        className="hidden"
                        aria-label="Archivos de la tarea"
                        accept={limits.mimes
                            .split(',')
                            .map((type) => `.${type}`)
                            .join(',')}
                        onChange={(event) => {
                            choose([...(event.target.files ?? [])]);
                            event.target.value = '';
                        }}
                    />
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={uploading}
                        onClick={() => input.current?.click()}
                    >
                        {uploading ? 'Subiendo…' : 'Agregar fotos o archivos'}
                    </Button>
                    <p className="text-muted-foreground">
                        Imágenes, PDF, Word, Excel o PowerPoint, hasta {maxMb}{' '}
                        MB cada uno.
                    </p>
                </div>
            )}
            {error && (
                <p role="alert" className="text-destructive">
                    {error}
                </p>
            )}
        </section>
    );
}
