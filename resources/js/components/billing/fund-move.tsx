import { router } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import type { FundOption } from '@/lib/funds';
import { expense as expenseFund } from '@/routes/condominium/billing/funds';

/**
 * FO1 (FON-03): el fondo con el que se pagó un egreso y, para quien gestiona, cambiarlo o sacarlo
 * (solo con el mes abierto y si el fondo alcanza: si no, el servidor lo rechaza con el motivo).
 */
export function FundMove({
    expenseId,
    fundId,
    fund,
    funds,
    canChange,
}: {
    expenseId: number;
    fundId: number | null;
    fund: string | null;
    funds: FundOption[];
    canChange: boolean;
}) {
    const [editing, setEditing] = useState(false);
    const [value, setValue] = useState(fundId === null ? '' : String(fundId));
    const [error, setError] = useState<string | undefined>();

    if (!editing || !canChange) {
        return (
            <span
                className="inline-flex flex-wrap items-center gap-2"
                data-fund
            >
                {fund ?? 'Ninguno (saldo libre)'}
                {canChange && (funds.length > 0 || fundId !== null) && (
                    <Button
                        type="button"
                        variant="link"
                        size="sm"
                        className="h-auto p-0"
                        onClick={() => setEditing(true)}
                    >
                        Cambiar
                    </Button>
                )}
            </span>
        );
    }

    return (
        <span className="inline-flex flex-col gap-1">
            <span className="inline-flex flex-wrap items-center gap-2">
                <NativeSelect
                    aria-label="Fondo"
                    className="h-8 w-56"
                    value={value}
                    onChange={(event) => setValue(event.target.value)}
                >
                    <option value="">Ninguno (saldo libre)</option>
                    {funds.map((option) => (
                        <option key={option.id} value={option.id}>
                            {option.name}
                        </option>
                    ))}
                </NativeSelect>
                <Button
                    type="button"
                    size="sm"
                    onClick={() =>
                        router.post(
                            expenseFund(expenseId).url,
                            { fund_id: value === '' ? null : Number(value) },
                            {
                                preserveScroll: true,
                                onSuccess: () => setEditing(false),
                                onError: (errors) => setError(errors.fund_id),
                            },
                        )
                    }
                >
                    Guardar
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    onClick={() => setEditing(false)}
                >
                    Cancelar
                </Button>
            </span>
            <InputError message={error} />
        </span>
    );
}
