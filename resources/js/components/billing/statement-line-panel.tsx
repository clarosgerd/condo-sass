import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import {
    ignore,
    match,
    register,
} from '@/routes/condominium/billing/treasuries/statements/lines';

export type Candidate = {
    type: 'payment' | 'refund' | 'expense' | 'transfer';
    id: number;
    date: string;
    amount: number;
    label: string;
    detail: string | null;
    reference: string | null;
};

export type RegisterOptions = {
    accounts: { value: number; label: string }[];
    suppliers: { value: number; label: string }[];
    units: { value: number; label: string }[];
    treasuries: { id: number; name: string; kind: string }[];
};

type Tab = 'match' | 'register' | 'ignore';

const days = (a: string, b: string) =>
    Math.abs(new Date(a).getTime() - new Date(b).getTime()) / 86_400_000;

/**
 * CO2 (CON-02 … CON-04): qué hacer con una línea por revisar: cruzarla con uno o varios
 * movimientos que suman su monto, registrar el movimiento que falta o marcarla como que no
 * corresponde.
 */
export function StatementLinePanel({
    statement,
    line,
    candidates,
    options,
    money,
}: {
    statement: number;
    line: {
        id: number;
        posted_on: string;
        amount: number;
        description: string;
    };
    candidates: Candidate[];
    options: RegisterOptions;
    money: (amount: number) => string;
}) {
    const [tab, setTab] = useState<Tab>('match');
    const [showAll, setShowAll] = useState(false);
    const key = (candidate: Candidate) => `${candidate.type}:${candidate.id}`;
    const route = { statement, line: line.id };

    // Del mismo sentido; primero los del mismo monto y después por cercanía de la fecha.
    const sameSign = candidates.filter(
        (candidate) => Math.sign(candidate.amount) === Math.sign(line.amount),
    );
    const sorted = [...sameSign].sort(
        (a, b) =>
            Number(b.amount === line.amount) -
                Number(a.amount === line.amount) ||
            days(a.date, line.posted_on) - days(b.date, line.posted_on),
    );
    const near = sorted.filter(
        (candidate) =>
            days(candidate.date, line.posted_on) <= 10 ||
            candidate.amount === line.amount,
    );
    const visible = showAll ? sorted : near;

    const matchForm = useForm<{ movements: { type: string; id: number }[] }>({
        movements: [],
    });
    const chosen = new Set(
        matchForm.data.movements.map(
            (movement) => `${movement.type}:${movement.id}`,
        ),
    );
    const sum = candidates
        .filter((candidate) => chosen.has(key(candidate)))
        .reduce((total, candidate) => total + candidate.amount, 0);
    const toggle = (candidate: Candidate, on: boolean) =>
        matchForm.setData(
            'movements',
            on
                ? [
                      ...matchForm.data.movements,
                      { type: candidate.type, id: candidate.id },
                  ]
                : matchForm.data.movements.filter(
                      (movement) =>
                          `${movement.type}:${movement.id}` !== key(candidate),
                  ),
        );

    const credit = line.amount > 0;
    const registerForm = useForm({
        kind: credit ? 'payment' : 'expense',
        account_id: '',
        supplier_id: '',
        description: line.description,
        unit_id: '',
        treasury_id: '',
    });
    const registerErrors = registerForm.errors as Record<
        string,
        string | undefined
    >;
    const ignoreForm = useForm({ note: '' });

    const submit =
        (action: () => void) =>
        (event: FormEvent): void => {
            event.preventDefault();
            action();
        };
    const keep = { preserveScroll: true };

    return (
        <div className="space-y-4 rounded-lg border bg-muted/30 p-4" data-panel>
            <div className="flex flex-wrap gap-2">
                {(
                    [
                        ['match', 'Cruzar con movimientos'],
                        ['register', 'Registrar lo que falta'],
                        ['ignore', 'No corresponde'],
                    ] as [Tab, string][]
                ).map(([value, label]) => (
                    <Button
                        key={value}
                        type="button"
                        size="sm"
                        variant={tab === value ? 'default' : 'outline'}
                        onClick={() => setTab(value)}
                    >
                        {label}
                    </Button>
                ))}
            </div>

            {tab === 'match' && (
                <form
                    className="space-y-3"
                    onSubmit={submit(() =>
                        matchForm.post(match(route).url, keep),
                    )}
                >
                    {visible.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No hay movimientos sin cruzar de este sentido cerca
                            de la fecha. Si falta en el sistema, registralo.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-md border bg-background">
                            {visible.map((candidate) => (
                                <li key={key(candidate)}>
                                    <label
                                        className="flex cursor-pointer items-start gap-3 px-3 py-2 text-sm"
                                        data-candidate={key(candidate)}
                                    >
                                        <Checkbox
                                            className="mt-0.5"
                                            checked={chosen.has(key(candidate))}
                                            onCheckedChange={(on) =>
                                                toggle(candidate, on === true)
                                            }
                                        />
                                        <span className="min-w-0 flex-1">
                                            {candidate.label}
                                            <span className="block text-xs text-muted-foreground">
                                                {formatDate(candidate.date)}
                                                {candidate.reference &&
                                                    ` · ${candidate.reference}`}
                                                {candidate.detail &&
                                                    candidate.detail !==
                                                        candidate.reference &&
                                                    ` · ${candidate.detail}`}
                                            </span>
                                        </span>
                                        <span
                                            className={cn(
                                                'whitespace-nowrap',
                                                candidate.amount ===
                                                    line.amount &&
                                                    'font-medium',
                                            )}
                                        >
                                            {money(candidate.amount)}
                                        </span>
                                    </label>
                                </li>
                            ))}
                        </ul>
                    )}
                    {!showAll && sorted.length > near.length && (
                        <button
                            type="button"
                            className="text-sm text-primary underline underline-offset-2"
                            onClick={() => setShowAll(true)}
                        >
                            Ver los {sorted.length} movimientos sin cruzar
                        </button>
                    )}
                    <p className="text-sm" data-sum>
                        Elegidos: {money(sum)} de {money(line.amount)}
                        {sum !== 0 && sum !== line.amount && (
                            <span className="text-destructive">
                                {' '}
                                · faltan {money(line.amount - sum)}
                            </span>
                        )}
                    </p>
                    <InputError message={matchForm.errors.movements} />
                    <Button
                        type="submit"
                        size="sm"
                        disabled={matchForm.processing || sum !== line.amount}
                    >
                        Cruzar
                    </Button>
                </form>
            )}

            {tab === 'register' && (
                <form
                    className="grid gap-4 sm:grid-cols-2"
                    onSubmit={submit(() =>
                        registerForm.post(register(route).url, keep),
                    )}
                >
                    <Field id={`kind-${line.id}`} label="Registrar como">
                        <NativeSelect
                            id={`kind-${line.id}`}
                            value={registerForm.data.kind}
                            onChange={(event) =>
                                registerForm.setData('kind', event.target.value)
                            }
                        >
                            {credit ? (
                                <option value="payment">
                                    Abono de una vivienda
                                </option>
                            ) : (
                                <option value="expense">
                                    Egreso (una comisión, un pago)
                                </option>
                            )}
                            <option value="transfer">
                                Traspaso con otra caja
                            </option>
                        </NativeSelect>
                    </Field>

                    {registerForm.data.kind === 'expense' && (
                        <>
                            <Field
                                id={`account-${line.id}`}
                                label="Cuenta de egreso"
                                error={registerErrors.account_id}
                            >
                                <NativeSelect
                                    id={`account-${line.id}`}
                                    value={registerForm.data.account_id}
                                    onChange={(event) =>
                                        registerForm.setData(
                                            'account_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">Elegí…</option>
                                    {options.accounts.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <Field
                                id={`supplier-${line.id}`}
                                label="Proveedor (opcional)"
                                error={registerErrors.supplier_id}
                            >
                                <NativeSelect
                                    id={`supplier-${line.id}`}
                                    value={registerForm.data.supplier_id}
                                    onChange={(event) =>
                                        registerForm.setData(
                                            'supplier_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">Ninguno</option>
                                    {options.suppliers.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                            <Field
                                id={`description-${line.id}`}
                                label="Descripción"
                                error={registerErrors.description}
                            >
                                <Input
                                    id={`description-${line.id}`}
                                    value={registerForm.data.description}
                                    maxLength={255}
                                    onChange={(event) =>
                                        registerForm.setData(
                                            'description',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </>
                    )}

                    {registerForm.data.kind === 'payment' && (
                        <Field
                            id={`unit-${line.id}`}
                            label="Vivienda"
                            error={registerErrors.unit_id}
                        >
                            <NativeSelect
                                id={`unit-${line.id}`}
                                value={registerForm.data.unit_id}
                                onChange={(event) =>
                                    registerForm.setData(
                                        'unit_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">Elegí…</option>
                                {options.units.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}

                    {registerForm.data.kind === 'transfer' && (
                        <Field
                            id={`treasury-${line.id}`}
                            label={credit ? 'Viene de' : 'Va a'}
                            error={
                                registerErrors.treasury_id ??
                                registerErrors.from_treasury_id ??
                                registerErrors.to_treasury_id
                            }
                        >
                            <NativeSelect
                                id={`treasury-${line.id}`}
                                value={registerForm.data.treasury_id}
                                onChange={(event) =>
                                    registerForm.setData(
                                        'treasury_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">Elegí…</option>
                                {options.treasuries.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    )}

                    <div className="space-y-2 sm:col-span-2">
                        <p className="text-xs text-muted-foreground">
                            Se registra el {formatDate(line.posted_on)} por{' '}
                            {money(Math.abs(line.amount))}, en esta cuenta y con
                            la referencia del banco.
                        </p>
                        <InputError
                            message={
                                registerErrors.kind ??
                                registerErrors.amount ??
                                registerErrors.spent_on ??
                                registerErrors.paid_on ??
                                registerErrors.transferred_on ??
                                registerErrors.line
                            }
                        />
                        <Button
                            type="submit"
                            size="sm"
                            disabled={registerForm.processing}
                        >
                            Registrar
                        </Button>
                    </div>
                </form>
            )}

            {tab === 'ignore' && (
                <form
                    className="space-y-3"
                    onSubmit={submit(() =>
                        ignoreForm.post(ignore(route).url, keep),
                    )}
                >
                    <Field
                        id={`note-${line.id}`}
                        label="Por qué no corresponde"
                        hint="Por ejemplo: un error del banco que se revirtió al día siguiente."
                        error={ignoreForm.errors.note}
                    >
                        <Input
                            id={`note-${line.id}`}
                            value={ignoreForm.data.note}
                            maxLength={255}
                            onChange={(event) =>
                                ignoreForm.setData('note', event.target.value)
                            }
                        />
                    </Field>
                    <Button
                        type="submit"
                        size="sm"
                        variant="outline"
                        disabled={ignoreForm.processing}
                    >
                        Marcar
                    </Button>
                </form>
            )}
        </div>
    );
}
