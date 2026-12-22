import { router } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { formatFileSize } from '@/lib/format';
import { acceptOf, filesProblem, uploadFiles } from '@/lib/uploads';
import type { FileLimits, TaskAttachment } from '@/types';

/** S1 (TAR-04): los archivos de una tarea o de una solicitud. Sin storeUrl, solo se miran. */
export function TaskAttachments({
    attachments,
    limits,
    fileUrl,
    storeUrl,
}: {
    attachments: TaskAttachment[];
    limits: FileLimits;
    /** Sirve para ver el archivo y para borrarlo. */
    fileUrl: (id: number) => string;
    storeUrl?: string;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const maxMb = Math.round(limits.max_kb / 1024);
    const free = limits.files - attachments.length;

    const choose = (url: string, files: File[]) => {
        const problem = filesProblem(files, limits, free);
        setError(problem);

        if (problem === null && files.length > 0) {
            setUploading(true);
            uploadFiles(url, files, setError, () => setUploading(false));
        }
    };

    if (attachments.length === 0 && !storeUrl) {
        return null;
    }

    return (
        <section className="space-y-3 text-sm">
            <h2 className="font-medium">
                Archivos{' '}
                <span className="font-normal text-muted-foreground tabular-nums">
                    {attachments.length}
                    {storeUrl && ` de ${limits.files}`}
                </span>
            </h2>

            {attachments.length > 0 && (
                <ul className="grid gap-3 sm:grid-cols-2">
                    {attachments.map((attachment) => {
                        const url = fileUrl(attachment.id);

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
                                                router.delete(url, {
                                                    preserveScroll: true,
                                                });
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

            {storeUrl && free > 0 && (
                <div className="space-y-2">
                    <input
                        ref={input}
                        type="file"
                        multiple
                        className="hidden"
                        aria-label="Archivos"
                        accept={acceptOf(limits.mimes)}
                        onChange={(event) => {
                            choose(storeUrl, [...(event.target.files ?? [])]);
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
