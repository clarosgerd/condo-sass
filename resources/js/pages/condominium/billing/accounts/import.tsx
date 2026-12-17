import { Head, usePage } from '@inertiajs/react';
import AccountImportController from '@/actions/App/Modules/Billing/Http/Controllers/AccountImportController';
import Heading from '@/components/heading';
import { ImportErrors } from '@/components/import/import-errors';
import { ImportStat, ImportUpload } from '@/components/import/import-upload';
import { index } from '@/routes/condominium/billing/accounts';

export default function AccountsImport({ maxRows }: { maxRows: number }) {
    const { flash } = usePage();
    const result = flash.accountImportResult;

    return (
        <>
            <Head title="Importar cuentas" />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading
                    title="Importar cuentas"
                    description={`Desde Excel o CSV, hasta ${maxRows} filas. Se puede volver a importar el mismo archivo: no duplica, actualiza.`}
                />

                <ol className="list-decimal space-y-1 pl-5 text-sm text-muted-foreground">
                    <li>
                        Bajá la plantilla y completá la hoja «Cuentas», una fila
                        por cuenta. La hoja «Instrucciones» explica cada
                        columna.
                    </li>
                    <li>
                        De las cuentas del sistema (EXPEN) solo se cambia el
                        nombre.
                    </li>
                    <li>
                        Subí el archivo. Las filas con error no se importan y
                        las podés bajar para corregirlas y volver a subirlas.
                    </li>
                </ol>

                <ImportUpload
                    templateUrl={AccountImportController.template().url}
                    form={AccountImportController.store.form()}
                />

                {result && (
                    <section className="space-y-4 rounded-lg border p-4">
                        <h2 className="font-medium">Resultado</h2>
                        <dl className="grid grid-cols-2 gap-3 text-sm">
                            <ImportStat
                                label="Cuentas creadas"
                                value={result.created}
                            />
                            <ImportStat
                                label="Cuentas actualizadas"
                                value={result.updated}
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
                                        ? AccountImportController.errors(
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

AccountsImport.layout = {
    breadcrumbs: [
        { title: 'Cuentas', href: index() },
        { title: 'Importar', href: AccountImportController.show() },
    ],
};
