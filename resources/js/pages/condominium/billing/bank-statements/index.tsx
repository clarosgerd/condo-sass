import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDate, formatMoney } from '@/lib/format';
import { show as treasuryShow } from '@/routes/condominium/billing/treasuries';
import {
    bankFees as bankFeesRoute,
    show,
    upload,
} from '@/routes/condominium/billing/treasuries/statements';

type Statement = {
    id: number;
    period_from: string;
    period_to: string;
    opening_balance: number;
    closing_balance: number;
    lines: number;
    duplicates: number;
    file_name: string;
    imported_by: string | null;
    created_at: string | null;
    closed_at: string | null;
};

type BankFees = {
    account_id: number | null;
    words: string[];
    accounts: { value: number; label: string }[];
};

/**
 * CO1 (CON-01): los extractos importados de una cuenta bancaria y la subida de uno nuevo. CO3: la
 * regla de los gastos bancarios que se cargan solos al importar.
 */
export default function StatementsIndex({
    treasury,
    statements,
    can,
    bank_fees,
}: {
    treasury: { id: number; name: string; is_active: boolean };
    statements: Statement[];
    can: { import: boolean; update: boolean };
    bank_fees: BankFees;
}) {
    const { tenant } = useTenant();
    const money = (amount: number) => formatMoney(amount, tenant?.currency);
    const form = useForm<{ file: File | null }>({ file: null });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(upload(treasury.id).url, { forceFormData: true });
    };

    return (
        <>
            <Head title={`Extractos · ${treasury.name}`} />

            <div className="max-w-5xl space-y-8 p-4">
                <Heading
                    title={`Extractos de ${treasury.name}`}
                    description="El extracto que baja del banco, en Excel o CSV. Al importarlo elegís qué columna es cada dato; la próxima vez se acuerda. Un movimiento que ya estaba en otro extracto no se repite."
                />

                {can.import && (
                    <form
                        onSubmit={submit}
                        className="flex flex-col gap-4 rounded-lg border p-4 sm:flex-row sm:items-end"
                        data-upload
                    >
                        <div className="min-w-0 flex-1">
                            <Field
                                id="file"
                                label="Archivo del extracto"
                                hint="Excel (.xlsx, .xls) o CSV, hasta 5 MB."
                                error={form.errors.file}
                            >
                                <Input
                                    id="file"
                                    type="file"
                                    accept=".xlsx,.xls,.csv"
                                    onChange={(event) =>
                                        form.setData(
                                            'file',
                                            event.target.files?.[0] ?? null,
                                        )
                                    }
                                />
                            </Field>
                        </div>
                        <Button
                            type="submit"
                            className="self-start sm:self-auto"
                            disabled={form.processing || !form.data.file}
                        >
                            Subir y elegir columnas
                        </Button>
                    </form>
                )}

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-2 font-medium">
                                    Período
                                </th>
                                <th className="hidden px-4 py-2 font-medium sm:table-cell">
                                    Archivo
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Saldo final
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Líneas
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {statements.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={4}
                                        className="px-4 py-6 text-center text-muted-foreground"
                                    >
                                        Todavía no hay extractos importados.
                                    </td>
                                </tr>
                            )}
                            {statements.map((statement) => (
                                <tr
                                    key={statement.id}
                                    className="border-t align-top"
                                    data-statement-row={statement.id}
                                >
                                    <td className="px-4 py-2">
                                        <Link
                                            href={show(statement.id)}
                                            className="font-medium hover:underline"
                                        >
                                            {formatDate(statement.period_from)}{' '}
                                            al {formatDate(statement.period_to)}
                                        </Link>
                                        {statement.closed_at && (
                                            <Badge
                                                variant="outline"
                                                className="ml-2"
                                            >
                                                Conciliado
                                            </Badge>
                                        )}
                                        <span className="block text-xs text-muted-foreground">
                                            {statement.imported_by
                                                ? `Lo importó ${statement.imported_by}`
                                                : 'Importado'}
                                            {statement.created_at &&
                                                ` el ${formatDate(statement.created_at)}`}
                                        </span>
                                    </td>
                                    <td className="hidden px-4 py-2 break-all text-muted-foreground sm:table-cell">
                                        {statement.file_name}
                                    </td>
                                    <td className="px-4 py-2 text-right whitespace-nowrap">
                                        {money(statement.closing_balance)}
                                    </td>
                                    <td className="px-4 py-2 text-right whitespace-nowrap">
                                        {statement.lines}
                                        {statement.duplicates > 0 && (
                                            <span className="block text-xs text-muted-foreground">
                                                {statement.duplicates} ya
                                                estaban
                                            </span>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {can.update && (
                    <BankFeesForm
                        key={`${bank_fees.account_id}-${bank_fees.words.join('|')}`}
                        treasuryId={treasury.id}
                        rule={bank_fees}
                    />
                )}

                <Button variant="outline" asChild>
                    <Link href={treasuryShow(treasury.id)}>
                        Volver a la cuenta
                    </Link>
                </Button>
            </div>
        </>
    );
}

/** CO3 (CON-06): qué débitos del extracto son gastos del banco y a qué cuenta de egreso van. */
function BankFeesForm({
    treasuryId,
    rule,
}: {
    treasuryId: number;
    rule: BankFees;
}) {
    const form = useForm<{ account_id: string; words: string }>({
        account_id: rule.account_id === null ? '' : String(rule.account_id),
        words: rule.words.join(', '),
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            account_id: data.account_id === '' ? null : Number(data.account_id),
            words: data.words,
        }));
        form.put(bankFeesRoute(treasuryId).url, { preserveScroll: true });
    };

    return (
        <form
            onSubmit={submit}
            className="space-y-4 rounded-lg border p-4"
            data-form="bank-fees"
        >
            <div className="space-y-1">
                <h2 className="font-medium">Gastos bancarios</h2>
                <p className="text-sm text-muted-foreground">
                    Al importar un extracto, los débitos con una de estas
                    palabras en la descripción (comisiones, ITF, mantenimiento
                    de la cuenta) se cargan solos como egreso. Si el gasto ya
                    estaba cargado, se propone ese y no se repite. Sin palabras,
                    no se carga nada solo.
                </p>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field
                    id="bank-fee-words"
                    label="Palabras"
                    hint="Separadas por coma. No importan las tildes ni las mayúsculas."
                    error={form.errors.words}
                >
                    <Input
                        id="bank-fee-words"
                        value={form.data.words}
                        onChange={(event) =>
                            form.setData('words', event.target.value)
                        }
                    />
                </Field>
                <Field
                    id="bank-fee-account"
                    label="Cuenta de egreso"
                    error={form.errors.account_id}
                >
                    <NativeSelect
                        id="bank-fee-account"
                        value={form.data.account_id}
                        onChange={(event) =>
                            form.setData('account_id', event.target.value)
                        }
                    >
                        <option value="">Gastos bancarios</option>
                        {rule.accounts.map((account) => (
                            <option key={account.value} value={account.value}>
                                {account.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>
            <Button type="submit" variant="outline" disabled={form.processing}>
                Guardar
            </Button>
        </form>
    );
}
