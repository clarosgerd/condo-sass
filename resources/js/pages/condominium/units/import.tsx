import { Form, Head, usePage } from '@inertiajs/react';
import { Download, FileSpreadsheet } from 'lucide-react';
import UnitImportController from '@/actions/App/Modules/Tenancy/Http/Controllers/UnitImportController';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { index } from '@/routes/condominium/units';

export default function UnitsImport({ maxRows }: { maxRows: number }) {
    const { UnitLabelPlural, unitLabel, unitLabelPlural } = useTenant();
    const { flash } = usePage();
    const result = flash.importResult;

    return (
        <>
            <Head title={`Importar ${unitLabelPlural}`} />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading
                    title={`Importar ${unitLabelPlural} y residentes`}
                    description={`Desde Excel o CSV, hasta ${maxRows} filas. Se puede volver a importar el mismo archivo: no duplica, actualiza.`}
                />

                <ol className="list-decimal space-y-1 pl-5 text-sm text-muted-foreground">
                    <li>
                        Bajá la plantilla y completá la hoja «Viviendas». La
                        hoja «Instrucciones» explica cada columna.
                    </li>
                    <li>
                        Una fila por residente; una {unitLabel} sin residentes
                        va con esas columnas vacías.
                    </li>
                    <li>
                        Subí el archivo. Las filas con error no se importan y
                        las podés bajar para corregirlas y volver a subirlas.
                    </li>
                </ol>

                <div className="flex flex-wrap items-end gap-4 rounded-lg border p-4">
                    <Button variant="outline" asChild>
                        <a href={UnitImportController.template().url}>
                            <Download />
                            Bajar plantilla
                        </a>
                    </Button>

                    <Form
                        {...UnitImportController.store.form()}
                        resetOnSuccess
                        className="flex flex-1 flex-wrap items-end gap-3"
                    >
                        {({ processing, errors }) => (
                            <>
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

                {result && (
                    <section className="space-y-4 rounded-lg border p-4">
                        <h2 className="font-medium">Resultado</h2>
                        <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                            <Stat
                                label={`${UnitLabelPlural} creadas`}
                                value={result.units_created}
                            />
                            <Stat
                                label={`${UnitLabelPlural} actualizadas`}
                                value={result.units_updated}
                            />
                            <Stat
                                label="Residentes agregados"
                                value={result.residents_added}
                            />
                            <Stat
                                label="Residentes actualizados"
                                value={result.residents_updated}
                            />
                        </dl>
                        <p className="text-sm">
                            {result.rows_imported} filas importadas
                            {result.rows_failed > 0 &&
                                `, ${result.rows_failed} con errores`}
                            .
                        </p>

                        {result.rows_failed > 0 && (
                            <div className="space-y-3">
                                {result.report && (
                                    <Button variant="outline" size="sm" asChild>
                                        <a
                                            href={
                                                UnitImportController.errors(
                                                    result.report,
                                                ).url
                                            }
                                        >
                                            <Download />
                                            Bajar filas con error
                                        </a>
                                    </Button>
                                )}
                                <div className="overflow-x-auto rounded-lg border">
                                    <table className="w-full text-sm">
                                        <thead className="bg-muted/50 text-left text-muted-foreground">
                                            <tr>
                                                <th className="px-4 py-2 font-medium">
                                                    Fila
                                                </th>
                                                <th className="px-4 py-2 font-medium">
                                                    Código
                                                </th>
                                                <th className="px-4 py-2 font-medium">
                                                    Motivo
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {result.errors.map((error) => (
                                                <tr
                                                    key={error.row}
                                                    className="border-t align-top"
                                                >
                                                    <td className="px-4 py-2">
                                                        {error.row}
                                                    </td>
                                                    <td className="px-4 py-2">
                                                        {error.code ?? '—'}
                                                    </td>
                                                    <td className="px-4 py-2">
                                                        {error.messages.join(
                                                            ' ',
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                {result.rows_failed > result.errors.length && (
                                    <p className="text-xs text-muted-foreground">
                                        Se muestran las primeras{' '}
                                        {result.errors.length}; el resto está en
                                        el Excel.
                                    </p>
                                )}
                            </div>
                        )}
                    </section>
                )}
            </div>
        </>
    );
}

function Stat({ label, value }: { label: string; value: number }) {
    return (
        <div className="rounded-md bg-muted/50 p-3">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="text-xl font-semibold">{value}</dd>
        </div>
    );
}

UnitsImport.layout = {
    breadcrumbs: [
        { title: 'Unidades', href: index() },
        { title: 'Importar', href: UnitImportController.show() },
    ],
};
