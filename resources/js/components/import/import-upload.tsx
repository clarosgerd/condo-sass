import { Form } from '@inertiajs/react';
import { Download, FileSpreadsheet } from 'lucide-react';
import type { ReactNode } from 'react';
import { Field } from '@/components/tenancy/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { RouteFormDefinition } from '@/wayfinder';

/** C5/E2/F4: bajar la plantilla y subir el archivo a importar. */
export function ImportUpload({
    templateUrl,
    form,
    fields,
}: {
    templateUrl: string;
    form: RouteFormDefinition<'post'>;
    /** F4: campos que viajan con el archivo (ocultos o visibles), dentro del mismo formulario. */
    fields?: (errors: Record<string, string>) => ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-end gap-4 rounded-lg border p-4">
            <Button variant="outline" asChild>
                <a href={templateUrl}>
                    <Download />
                    Bajar plantilla
                </a>
            </Button>

            <Form
                {...form}
                resetOnSuccess
                className="flex flex-1 flex-wrap items-end gap-3"
            >
                {({ processing, errors }) => (
                    <>
                        {fields?.(errors)}
                        <div className="min-w-64 flex-1">
                            <Field
                                id="file"
                                label="Archivo"
                                error={errors.file}
                            >
                                <Input
                                    id="file"
                                    name="file"
                                    type="file"
                                    accept=".xlsx,.xls,.csv"
                                    required
                                />
                            </Field>
                        </div>
                        <Button disabled={processing}>
                            <FileSpreadsheet />
                            {processing ? 'Importando…' : 'Importar'}
                        </Button>
                    </>
                )}
            </Form>
        </div>
    );
}

export function ImportStat({ label, value }: { label: string; value: number }) {
    return (
        <div className="rounded-md bg-muted/50 p-3">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="text-xl font-semibold">{value}</dd>
        </div>
    );
}
