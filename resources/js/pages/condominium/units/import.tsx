import { Head, usePage } from '@inertiajs/react';
import UnitImportController from '@/actions/App/Modules/Tenancy/Http/Controllers/UnitImportController';
import Heading from '@/components/heading';
import { ImportErrors } from '@/components/import/import-errors';
import { ImportStat, ImportUpload } from '@/components/import/import-upload';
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

                <ImportUpload
                    templateUrl={UnitImportController.template().url}
                    form={UnitImportController.store.form()}
                />

                {result && (
                    <section className="space-y-4 rounded-lg border p-4">
                        <h2 className="font-medium">Resultado</h2>
                        <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                            <ImportStat
                                label={`${UnitLabelPlural} creadas`}
                                value={result.units_created}
                            />
                            <ImportStat
                                label={`${UnitLabelPlural} actualizadas`}
                                value={result.units_updated}
                            />
                            <ImportStat
                                label="Residentes agregados"
                                value={result.residents_added}
                            />
                            <ImportStat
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
                            <ImportErrors
                                errors={result.errors}
                                failed={result.rows_failed}
                                reportUrl={
                                    result.report
                                        ? UnitImportController.errors(
                                              result.report,
                                          ).url
                                        : null
                                }
                            />
                        )}
                    </section>
                )}
            </div>
        </>
    );
}

UnitsImport.layout = {
    breadcrumbs: [
        { title: 'Unidades', href: index() },
        { title: 'Importar', href: UnitImportController.show() },
    ],
};
