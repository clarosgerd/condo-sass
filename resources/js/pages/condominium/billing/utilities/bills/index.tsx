import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatMoney } from '@/lib/format';
import { monthLabel } from '@/lib/rates';
import {
    bills as billsIndex,
    readings,
} from '@/routes/condominium/billing/utilities';
import { show, store } from '@/routes/condominium/billing/utilities/bills';
import type { Paginated } from '@/types';
import type { UtilityBillSummary } from '@/types/utilities';

const tone: Record<
    UtilityBillSummary['status'],
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    pending: 'secondary',
    extracted: 'default',
    failed: 'destructive',
    verified: 'outline',
    discarded: 'outline',
};

/**
 * SP6 (doc 22): las facturas y avisos de servicios. Se suben en PDF o en foto, se leen solos y
 * cada una se verifica antes de cobrar.
 */
export default function UtilityBills({
    bills,
    filter,
    ai_enabled,
}: {
    bills: Paginated<UtilityBillSummary>;
    filter: 'abiertas' | 'todas';
    ai_enabled: boolean;
}) {
    const { tenant } = useTenant();
    const currency = tenant?.currency ?? 'BOB';
    const form = useForm<{ files: File[] }>({ files: [] });
    const reading = bills.data.some((bill) => bill.status === 'pending');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store().url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    const fileErrors = Object.entries(form.errors)
        .filter(([key]) => key.startsWith('files'))
        .map(([, message]) => message);

    return (
        <>
            <Head title="Facturas de servicios" />

            <div className="max-w-5xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Facturas de servicios"
                        description="Subí la factura o el aviso de cada vivienda (PDF o foto). Se lee solo y te queda para revisar: recién al confirmarla se cobra."
                    />
                    <Button variant="outline" asChild>
                        <Link href={readings()}>Lecturas</Link>
                    </Button>
                </div>

                {!ai_enabled && (
                    <p className="rounded-md border border-dashed p-3 text-sm text-muted-foreground">
                        La lectura con IA no está configurada: de los PDF se
                        reconoce la empresa y el resto lo completás vos.
                    </p>
                )}

                <form
                    onSubmit={submit}
                    className="flex flex-wrap items-end gap-4"
                >
                    <Field
                        id="files"
                        label="Facturas (hasta 10, de 5 MB cada una)"
                        error={fileErrors[0]}
                    >
                        <Input
                            id="files"
                            type="file"
                            multiple
                            accept=".pdf,.jpg,.jpeg,.png,.webp"
                            onChange={(event) =>
                                form.setData(
                                    'files',
                                    Array.from(event.target.files ?? []),
                                )
                            }
                        />
                    </Field>
                    <Button
                        disabled={
                            form.processing || form.data.files.length === 0
                        }
                    >
                        Subir
                    </Button>
                </form>

                <div className="flex items-center gap-3 text-sm">
                    <Link
                        href={billsIndex()}
                        className={
                            filter === 'abiertas'
                                ? 'font-medium'
                                : 'text-muted-foreground underline underline-offset-4'
                        }
                    >
                        Por revisar
                    </Link>
                    <Link
                        href={billsIndex({ query: { estado: 'todas' } })}
                        className={
                            filter === 'todas'
                                ? 'font-medium'
                                : 'text-muted-foreground underline underline-offset-4'
                        }
                    >
                        Todas
                    </Link>
                    {reading && (
                        <Button
                            variant="link"
                            className="h-auto p-0"
                            onClick={() => router.reload({ only: ['bills'] })}
                        >
                            Actualizar
                        </Button>
                    )}
                </div>

                {bills.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {filter === 'abiertas'
                            ? 'No hay facturas por revisar.'
                            : 'Todavía no subiste facturas.'}
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-md border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="p-2 font-medium">Archivo</th>
                                    <th className="p-2 font-medium">Empresa</th>
                                    <th className="p-2 font-medium">
                                        Vivienda
                                    </th>
                                    <th className="p-2 font-medium">Mes</th>
                                    <th className="p-2 text-right font-medium">
                                        Monto
                                    </th>
                                    <th className="p-2 font-medium">Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                {bills.data.map((bill) => (
                                    <tr key={bill.id} className="border-t">
                                        <td className="p-2">
                                            <Link
                                                href={show(bill.id)}
                                                className="underline underline-offset-4"
                                            >
                                                {bill.name}
                                            </Link>
                                        </td>
                                        <td className="p-2">
                                            {bill.provider ?? '—'}
                                        </td>
                                        <td className="p-2">
                                            {bill.unit ?? '—'}
                                        </td>
                                        <td className="p-2">
                                            {bill.period
                                                ? monthLabel(bill.period)
                                                : '—'}
                                        </td>
                                        <td className="p-2 text-right tabular-nums">
                                            {bill.amount === null
                                                ? '—'
                                                : formatMoney(
                                                      bill.amount,
                                                      currency,
                                                  )}
                                        </td>
                                        <td className="p-2">
                                            <Badge variant={tone[bill.status]}>
                                                {bill.status_label}
                                            </Badge>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {bills.last_page > 1 && (
                    <div className="flex items-center justify-between text-sm">
                        <span className="text-muted-foreground">
                            {bills.from}–{bills.to} de {bills.total}
                        </span>
                        <div className="flex gap-2">
                            {bills.prev_page_url && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link
                                        href={bills.prev_page_url}
                                        preserveScroll
                                    >
                                        Anterior
                                    </Link>
                                </Button>
                            )}
                            {bills.next_page_url && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link
                                        href={bills.next_page_url}
                                        preserveScroll
                                    >
                                        Siguiente
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

UtilityBills.layout = {
    breadcrumbs: [
        { title: 'Servicios', href: readings() },
        { title: 'Facturas', href: billsIndex() },
    ],
};
