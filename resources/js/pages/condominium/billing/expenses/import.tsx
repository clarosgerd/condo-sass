import { Head, usePage } from '@inertiajs/react';
import ExpenseImportController from '@/actions/App/Modules/Billing/Http/Controllers/ExpenseImportController';
import Heading from '@/components/heading';
import { ImportErrors } from '@/components/import/import-errors';
import { ImportStat, ImportUpload } from '@/components/import/import-upload';
import { formatMoney } from '@/lib/format';
import { index } from '@/routes/condominium/billing/expenses';

export default function ExpensesImport({ maxRows }: { maxRows: number }) {
    const { flash } = usePage();
    const result = flash.expenseImportResult;

    return (
        <>
            <Head title="Importar egresos" />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading
                    title="Importar egresos"
                    description={`Desde Excel o CSV, hasta ${maxRows} filas: por ejemplo, los gastos de meses anteriores. Cada fila queda como un egreso cargado a mano.`}
                />

                <ol className="list-decimal space-y-1 pl-5 text-sm text-muted-foreground">
                    <li>
                        Bajá la plantilla y completá la hoja «Egresos», una fila
                        por gasto. La hoja «Instrucciones» explica cada columna
                        y trae los códigos de cuenta y los proveedores.
                    </li>
                    <li>
                        La cuenta va por código y el proveedor por nombre, tal
                        como están cargados. Un proveedor nuevo se carga antes
                        en Proveedores.
                    </li>
                    <li>
                        Subí el archivo. Las filas con error, o iguales a un
                        egreso ya registrado, no se importan: las podés bajar,
                        corregir y volver a subir.
                    </li>
                </ol>

                <ImportUpload
                    templateUrl={ExpenseImportController.template().url}
                    form={ExpenseImportController.store.form()}
                />

                {result && (
                    <section className="space-y-4 rounded-lg border p-4">
                        <h2 className="font-medium">Resultado</h2>
                        <dl className="grid grid-cols-2 gap-3 text-sm">
                            <ImportStat
                                label="Egresos registrados"
                                value={result.created}
                            />
                            <div className="rounded-md bg-muted/50 p-3">
                                <dt className="text-muted-foreground">
                                    Por un total de
                                </dt>
                                <dd
                                    className="text-xl font-semibold whitespace-nowrap"
                                    data-import-amount
                                >
                                    {formatMoney(result.amount)}
                                </dd>
                            </div>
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
                                codeLabel="Detalle"
                                reportUrl={
                                    result.report
                                        ? ExpenseImportController.errors(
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

ExpensesImport.layout = {
    breadcrumbs: [
        { title: 'Egresos', href: index() },
        { title: 'Importar', href: ExpenseImportController.show() },
    ],
};
