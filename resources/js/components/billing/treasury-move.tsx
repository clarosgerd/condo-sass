import { router } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import type { TreasuryForms } from '@/lib/treasuries';
import { move } from '@/routes/condominium/billing/treasuries';

/**
 * CJ1 (CAJ-01): la caja de un abono, egreso o reintegro y, para quien gestiona, cambiarla si quedó
 * mal asignada (solo con el mes abierto: si no, el servidor lo rechaza con el motivo).
 */
export function TreasuryMove({
    kind,
    id,
    treasuryId,
    treasury,
    treasuries,
    canMove,
}: {
    kind: 'payment' | 'expense' | 'refund';
    id: number;
    treasuryId: number;
    treasury: string;
    treasuries: TreasuryForms;
    canMove: boolean;
}) {
    const [editing, setEditing] = useState(false);
    const [value, setValue] = useState(String(treasuryId));
    const [error, setError] = useState<string | undefined>();
    const others = treasuries.options.length > 1;

    if (!editing || !canMove) {
        return (
            <span
                className="inline-flex flex-wrap items-center gap-2"
                data-treasury
            >
                {treasury}
                {canMove && others && (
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
                    aria-label="Caja"
                    className="h-8 w-56"
                    value={value}
                    onChange={(event) => setValue(event.target.value)}
                >
                    {treasuries.options.map((option) => (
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
                            move().url,
                            { kind, id, treasury_id: Number(value) },
                            {
                                preserveScroll: true,
                                onSuccess: () => setEditing(false),
                                onError: (errors) =>
                                    setError(errors.treasury_id),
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
