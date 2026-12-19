import { Head, Link, router, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import { ImportErrors } from '@/components/import/import-errors';
import { ImportStat, ImportUpload } from '@/components/import/import-upload';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney } from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import { consumption, summary } from '@/routes/condominium/billing/charges';
import { show as batchShow } from '@/routes/condominium/billing/charges/batches';
import {
    errors as errorsReport,
    store,
    template,
} from '@/routes/condominium/billing/charges/consumption';

export default function ChargesConsumption({
    accounts,
    account_id,
    month,
    max_month,
    maxRows,
}: {
    accounts: { value: number; label: string }[];
    account_id: number | null;
    month: string;
    max_month: string;
    maxRows: number;
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const { flash } = usePage();
    const result = flash.consumptionImportResult;

    // Elegir cuenta y mes cambia la plantilla (trae las lecturas anteriores de esa cuenta).
    const choose = (changes: { cuenta?: number | null; mes?: string }) => {
        const query: Record<string, string | number> = {};
        const cuenta = 'cuenta' in changes ? changes.cuenta : account_id;

        if (cuenta) {
            query.cuenta = cuenta;
        }

        query.mes = changes.mes ?? month;

        router.get(consumption().url, query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    return (
        <>
            <Head title="Cargar consumos" />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading
                    title="Cargar consumos"
                    description={`Para cuentas por consumo, como el agua: una fila por unidad con su monto o sus lecturas, hasta ${maxRows} filas. Volver a subir el archivo no duplica.`}
                />

                <div className="grid gap-6 sm:grid-cols-2">
                    <Field id="account" label="Cuenta">
                        <NativeSelect
                            id="account"
                            value={account_id ?? ''}
                            onChange={(event) =>
                                choose({
                                    cuenta: event.target.value
                                        ? Number(event.target.value)
                                        : null,
                                })
                            }
                        >
                            <option value="">Elegí una cuenta</option>
                            {accounts.map((account) => (
                                <option
                                    key={account.value}
                                    value={account.value}
                                >
                                    {account.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field
                        id="period"
                        label="Mes"
                        hint="Hasta el mes que viene."
                    >
                        <Input
                            id="period"
                            type="month"
                            value={month}
                            max={max_month}
                            onChange={(event) =>
                                event.target.value &&
                                choose({ mes: event.target.value })
                            }
                        />
                    </Field>
                </div>

                {account_id === null ? (
                    <p className="text-sm text-muted-foreground">
                        Elegí la cuenta para bajar su plantilla y subir los
                        consumos.
                    </p>
                ) : (
                    <>
                        <ol className="list-decimal space-y-1 pl-5 text-sm text-muted-foreground">
                            <li>
                                Bajá la plantilla de {monthLabel(month)}: trae
                                las unidades y la lectura anterior de cada una.
                            </li>
                            <li>
                                Completá la lectura actual, o directamente el
                                monto. Con lecturas se cobra (actual − anterior)
                                × el precio por unidad.
                            </li>
                            <li>
                                Subí el archivo. Las filas con error no se
                                importan y las podés bajar para corregirlas.
                            </li>
                        </ol>

                        <ImportUpload
                            templateUrl={
                                template({
                                    query: { cuenta: account_id, mes: month },
                                }).url
                            }
                            form={store.form()}
                            fields={(errors) => (
                                <>
                                    <input
                                        type="hidden"
                                        name="account_id"
                                        value={account_id}
                                    />
                                    <input
                                        type="hidden"
                                        name="period"
                                        value={month}
                                    />
                                    <div className="w-44">
                                        <Field
                                            id="unit_price"
                                            label="Precio por unidad"
                                            hint="Bs por m³; solo para lecturas."
                                            error={
                                                errors.unit_price ??
                                                errors.account_id ??
                                                errors.period
                                            }
                                        >
                                            <Input
                                                id="unit_price"
                                                name="unit_price"
                                                inputMode="decimal"
                                                placeholder="0.00"
                                            />
                                        </Field>
                                    </div>
                                </>
                            )}
                        />
                    </>
                )}

                {result && (
                    <section className="space-y-4 rounded-lg border p-4">
                        <h2 className="font-medium">Resultado</h2>
                        <dl className="grid grid-cols-3 gap-3 text-sm">
                            <ImportStat
                                label="Cargos creados"
                                value={result.charges}
                            />
                            <ImportStat
                                label="Sin consumo"
                                value={result.without_consumption}
                            />
                            <ImportStat
                                label="Filas con errores"
                                value={result.rows_failed}
                            />
                        </dl>
                        {result.charges > 0 && (
                            <p className="text-sm">
                                Se cargaron{' '}
                                {formatMoney(result.total, currency)}.
                                {result.batch_id && (
                                    <Button
                                        variant="link"
                                        asChild
                                        className="h-auto px-2"
                                    >
                                        <Link href={batchShow(result.batch_id)}>
                                            Ver los cargos
                                        </Link>
                                    </Button>
                                )}
                            </p>
                        )}

                        {result.rows_failed > 0 && (
                            <ImportErrors
                                errors={result.errors}
                                failed={result.rows_failed}
                                reportUrl={
                                    result.report
                                        ? errorsReport(result.report).url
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

ChargesConsumption.layout = {
    breadcrumbs: [
        { title: 'Cargos', href: summary() },
        { title: 'Cargar consumos', href: consumption() },
    ],
};
