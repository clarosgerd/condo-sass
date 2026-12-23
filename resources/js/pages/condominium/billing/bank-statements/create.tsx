import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import {
    create,
    index,
    store,
} from '@/routes/condominium/billing/treasuries/statements';

type Mapping = {
    first_row?: number | string;
    date?: string;
    description?: string;
    reference?: string;
    amounts?: 'split' | 'signed';
    debit?: string;
    credit?: string;
    amount?: string;
    balance?: string;
    decimal?: ',' | '.';
};

type PreviewLine = {
    row: number;
    posted_on: string;
    description: string;
    reference: string | null;
    amount: number;
    balance: number | null;
};

type Preview = {
    lines: PreviewLine[];
    count: number;
    errors: string[];
    credits: number;
    debits: number;
};

const COLUMNS: { key: keyof Mapping; label: string; optional?: boolean }[] = [
    { key: 'date', label: 'Fecha' },
    { key: 'description', label: 'Descripción', optional: true },
    { key: 'reference', label: 'Referencia o comprobante', optional: true },
];

/** CO1 (CON-01): el segundo paso de la importación: qué columna es cada dato, con la vista previa. */
export default function StatementCreate({
    treasury,
    file,
    file_name,
    columns,
    rows,
    total_rows,
    mapping: initial,
    saved,
    preview,
}: {
    treasury: { id: number; name: string };
    file: string;
    file_name: string;
    columns: string[];
    rows: (string | null)[][];
    total_rows: number;
    mapping: Mapping;
    saved: boolean;
    preview: Preview | null;
}) {
    const { tenant } = useTenant();
    const money = (amount: number) => formatMoney(amount, tenant?.currency);
    const [mapping, setMapping] = useState<Mapping>({
        amounts: 'split',
        decimal: ',',
        ...initial,
    });
    const form = useForm({
        file,
        file_name,
        opening_balance: '',
        closing_balance: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const set = (key: keyof Mapping, value: string) =>
        setMapping((current) => ({ ...current, [key]: value }));
    const firstRow = Number(mapping.first_row) || 0;

    const look = () =>
        router.get(
            create(treasury.id).url,
            { file, name: file_name, mapping },
            { preserveState: true, preserveScroll: true },
        );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, mapping }));
        form.post(store(treasury.id).url, { preserveScroll: true });
    };

    const columnSelect = (
        key: keyof Mapping,
        label: string,
        optional = false,
    ) => (
        <Field
            key={key}
            id={`mapping-${key}`}
            label={label}
            error={errors[`mapping.${key}`]}
        >
            <NativeSelect
                id={`mapping-${key}`}
                value={(mapping[key] as string | undefined) ?? ''}
                onChange={(event) => set(key, event.target.value)}
            >
                <option value="">{optional ? 'No tiene' : 'Elegí…'}</option>
                {columns.map((column) => (
                    <option key={column} value={column}>
                        Columna {column}
                    </option>
                ))}
            </NativeSelect>
        </Field>
    );

    return (
        <>
            <Head title={`Importar extracto · ${treasury.name}`} />

            <div className="max-w-6xl space-y-8 p-4">
                <Heading
                    title="Importar extracto"
                    description={`${treasury.name} · ${file_name}. Decí qué columna es cada dato y mirá cómo queda antes de importar.${saved ? ' Están las columnas de la vez pasada.' : ''}`}
                />

                <section className="space-y-2">
                    <h2 className="text-sm font-medium">
                        El archivo
                        <span className="font-normal text-muted-foreground">
                            {' '}
                            · {total_rows} filas
                            {total_rows > rows.length &&
                                `, se ven las primeras ${rows.length}`}
                        </span>
                    </h2>
                    <div
                        className="max-h-96 overflow-auto rounded-lg border"
                        data-grid
                    >
                        <table className="w-full text-xs">
                            <thead className="sticky top-0 bg-muted text-left">
                                <tr>
                                    <th className="px-2 py-1 font-medium text-muted-foreground">
                                        Fila
                                    </th>
                                    {columns.map((column) => (
                                        <th
                                            key={column}
                                            className="px-2 py-1 font-medium"
                                        >
                                            {column}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((row, offset) => (
                                    <tr
                                        key={offset}
                                        className={cn(
                                            'border-t',
                                            offset + 1 < firstRow &&
                                                'text-muted-foreground',
                                            offset + 1 === firstRow &&
                                                'bg-primary/10',
                                        )}
                                    >
                                        <td className="px-2 py-1 text-muted-foreground">
                                            {offset + 1}
                                        </td>
                                        {columns.map((column, index) => (
                                            <td
                                                key={column}
                                                className="max-w-56 truncate px-2 py-1 whitespace-nowrap"
                                            >
                                                {row[index] ?? ''}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                <form onSubmit={submit} className="space-y-6">
                    <section className="space-y-4 rounded-lg border p-4">
                        <h2 className="font-medium">Las columnas</h2>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <Field
                                id="mapping-first_row"
                                label="Fila del primer movimiento"
                                hint="Las de arriba (títulos, datos de la cuenta) no se leen."
                                error={errors['mapping.first_row']}
                            >
                                <Input
                                    id="mapping-first_row"
                                    type="number"
                                    min={1}
                                    value={mapping.first_row ?? ''}
                                    onChange={(event) =>
                                        set('first_row', event.target.value)
                                    }
                                />
                            </Field>
                            {COLUMNS.map((column) =>
                                columnSelect(
                                    column.key,
                                    column.label,
                                    column.optional,
                                ),
                            )}
                            <Field
                                id="mapping-amounts"
                                label="Los montos vienen"
                            >
                                <NativeSelect
                                    id="mapping-amounts"
                                    value={mapping.amounts}
                                    onChange={(event) =>
                                        set('amounts', event.target.value)
                                    }
                                >
                                    <option value="split">
                                        En dos columnas: débito y crédito
                                    </option>
                                    <option value="signed">
                                        En una columna, con signo
                                    </option>
                                </NativeSelect>
                            </Field>
                            {mapping.amounts === 'signed' ? (
                                columnSelect('amount', 'Monto')
                            ) : (
                                <>
                                    {columnSelect(
                                        'debit',
                                        'Débito (lo que sale)',
                                    )}
                                    {columnSelect(
                                        'credit',
                                        'Crédito (lo que entra)',
                                    )}
                                </>
                            )}
                            {columnSelect('balance', 'Saldo', true)}
                            <Field
                                id="mapping-decimal"
                                label="Los decimales van con"
                            >
                                <NativeSelect
                                    id="mapping-decimal"
                                    value={mapping.decimal}
                                    onChange={(event) =>
                                        set('decimal', event.target.value)
                                    }
                                >
                                    <option value=",">Coma: 1.234,56</option>
                                    <option value=".">Punto: 1,234.56</option>
                                </NativeSelect>
                            </Field>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={look}
                            data-look
                        >
                            Ver cómo queda
                        </Button>
                    </section>

                    {preview && (
                        <section className="space-y-3" data-preview>
                            <h2 className="font-medium">Cómo queda</h2>
                            {preview.errors.length > 0 ? (
                                <Alert
                                    variant="destructive"
                                    data-preview-errors
                                >
                                    <AlertTitle>
                                        Así no se puede importar
                                    </AlertTitle>
                                    <AlertDescription>
                                        <ul className="list-disc pl-4">
                                            {preview.errors.map((error) => (
                                                <li key={error}>{error}</li>
                                            ))}
                                        </ul>
                                    </AlertDescription>
                                </Alert>
                            ) : (
                                <p className="text-sm" data-preview-count>
                                    {preview.count} movimientos: entran{' '}
                                    {money(preview.credits)} y salen{' '}
                                    {money(preview.debits)}.
                                </p>
                            )}
                            {preview.lines.length > 0 && (
                                <div className="overflow-x-auto rounded-lg border">
                                    <table className="w-full text-sm">
                                        <thead className="bg-muted/50 text-left">
                                            <tr>
                                                <th className="px-3 py-2 font-medium">
                                                    Fecha
                                                </th>
                                                <th className="px-3 py-2 font-medium">
                                                    Descripción
                                                </th>
                                                <th className="px-3 py-2 text-right font-medium">
                                                    Monto
                                                </th>
                                                <th className="hidden px-3 py-2 text-right font-medium sm:table-cell">
                                                    Saldo
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {preview.lines.map((line) => (
                                                <tr
                                                    key={line.row}
                                                    className="border-t align-top"
                                                >
                                                    <td className="px-3 py-2 whitespace-nowrap">
                                                        {formatDate(
                                                            line.posted_on,
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        {line.description}
                                                        {line.reference && (
                                                            <span className="block text-xs text-muted-foreground">
                                                                {line.reference}
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td
                                                        className={cn(
                                                            'px-3 py-2 text-right whitespace-nowrap',
                                                            line.amount < 0 &&
                                                                'text-destructive',
                                                        )}
                                                    >
                                                        {money(line.amount)}
                                                    </td>
                                                    <td className="hidden px-3 py-2 text-right whitespace-nowrap text-muted-foreground sm:table-cell">
                                                        {line.balance === null
                                                            ? '—'
                                                            : money(
                                                                  line.balance,
                                                              )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </section>
                    )}

                    <section className="space-y-4 rounded-lg border p-4">
                        <h2 className="font-medium">Los saldos del extracto</h2>
                        <p className="text-sm text-muted-foreground">
                            Si el archivo tiene la columna de saldo, salen de
                            ahí. Si no, copialos del extracto.
                        </p>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field
                                id="opening_balance"
                                label="Saldo inicial"
                                error={form.errors.opening_balance}
                            >
                                <Input
                                    id="opening_balance"
                                    inputMode="decimal"
                                    value={form.data.opening_balance}
                                    onChange={(event) =>
                                        form.setData(
                                            'opening_balance',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                id="closing_balance"
                                label="Saldo final"
                                error={form.errors.closing_balance}
                            >
                                <Input
                                    id="closing_balance"
                                    inputMode="decimal"
                                    value={form.data.closing_balance}
                                    onChange={(event) =>
                                        form.setData(
                                            'closing_balance',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </div>
                    </section>

                    <InputError message={errors.rows ?? form.errors.file} />
                    <div className="flex flex-wrap gap-3">
                        <Button
                            type="submit"
                            disabled={form.processing}
                            data-import
                        >
                            Importar
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={index(treasury.id)}>Cancelar</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}
