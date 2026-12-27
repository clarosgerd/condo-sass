import { Field } from '@/components/tenancy/field';
import { Input } from '@/components/ui/input';

/**
 * SP1 (PLT-08): hasta 3 capturas o PDF. El error de cada archivo llega como attachments.0, attachments.1…
 */
export function AttachmentsField({
    files,
    onChange,
    errors,
    maxFiles,
    maxKb,
}: {
    files: File[];
    onChange: (files: File[]) => void;
    errors: Partial<Record<string, string>>;
    maxFiles: number;
    maxKb: number;
}) {
    const error =
        errors.attachments ??
        Object.entries(errors).find(([key]) =>
            key.startsWith('attachments.'),
        )?.[1];

    return (
        <Field
            id="attachments"
            label="Capturas (opcional)"
            hint={`Hasta ${maxFiles} imágenes o PDF, de hasta ${Math.round(maxKb / 1024)} MB cada uno.`}
            error={error}
        >
            <Input
                id="attachments"
                type="file"
                multiple
                accept="image/jpeg,image/png,image/webp,application/pdf"
                onChange={(event) =>
                    onChange(
                        Array.from(event.target.files ?? []).slice(0, maxFiles),
                    )
                }
            />
            {files.length > 0 && (
                <p className="text-xs text-muted-foreground">
                    {files.map((file) => file.name).join(' · ')}
                </p>
            )}
        </Field>
    );
}
