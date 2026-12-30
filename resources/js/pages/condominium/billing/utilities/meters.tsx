import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { meters, readings } from '@/routes/condominium/billing/utilities';
import { save } from '@/routes/condominium/billing/utilities/meters';
import type {
    ServiceAccountOption,
    UtilityMeterRow,
    UtilityProviderOption,
} from '@/types/utilities';

/**
 * SP5 (doc 22): los medidores de una cuenta de servicio: por vivienda, la empresa y el número de
 * suministro de su aviso. Dejar los dos vacíos saca el medidor (sus lecturas quedan).
 */
export default function UtilityMeters({
    accounts,
    account_id,
    providers,
    rows,
}: {
    accounts: ServiceAccountOption[];
    account_id: number | null;
    providers: UtilityProviderOption[];
    rows: UtilityMeterRow[];
}) {
    const form = useForm({
        account_id: account_id ?? 0,
        meters: rows.map((row) => ({
            unit_id: row.unit_id,
            utility_provider_id: row.utility_provider_id
                ? String(row.utility_provider_id)
                : '',
            supply_number: row.supply_number ?? '',
        })),
    });

    const edit = (
        index: number,
        key: 'utility_provider_id' | 'supply_number',
        value: string,
    ) => {
        form.setData(
            'meters',
            form.data.meters.map((meter, position) =>
                position === index ? { ...meter, [key]: value } : meter,
            ),
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(save().url, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Medidores" />

            <div className="max-w-4xl space-y-6 p-4">
                <Heading
                    title="Medidores"
                    description="Por vivienda, la empresa y el número de suministro que figura en su aviso. Sirven para ubicar la lectura de cada una."
                />

                <div className="w-full sm:w-80">
                    <Field id="account" label="Cuenta">
                        <NativeSelect
                            id="account"
                            value={account_id ?? ''}
                            onChange={(event) =>
                                router.get(
                                    meters().url,
                                    { cuenta: Number(event.target.value) },
                                    { replace: true },
                                )
                            }
                        >
                            {accounts.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </div>

                {account_id !== null && rows.length > 0 && (
                    <form onSubmit={submit} className="space-y-4">
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-3 py-2">Unidad</th>
                                        <th className="px-3 py-2">Empresa</th>
                                        <th className="px-3 py-2">
                                            Nro. de suministro
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {rows.map((row, index) => {
                                        const meter = form.data.meters[index];
                                        const provider = providers.find(
                                            (item) =>
                                                String(item.value) ===
                                                meter.utility_provider_id,
                                        );
                                        const error =
                                            form.errors[
                                                `meters.${index}.utility_provider_id` as keyof typeof form.errors
                                            ] ??
                                            form.errors[
                                                `meters.${index}.supply_number` as keyof typeof form.errors
                                            ];

                                        return (
                                            <tr key={row.unit_id}>
                                                <td className="px-3 py-2 font-medium">
                                                    {row.code}
                                                </td>
                                                <td className="px-3 py-1">
                                                    <NativeSelect
                                                        aria-label={`${row.code}: empresa`}
                                                        className="h-8"
                                                        value={
                                                            meter.utility_provider_id
                                                        }
                                                        onChange={(event) =>
                                                            edit(
                                                                index,
                                                                'utility_provider_id',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    >
                                                        <option value="">
                                                            —
                                                        </option>
                                                        {providers.map(
                                                            (item) => (
                                                                <option
                                                                    key={
                                                                        item.value
                                                                    }
                                                                    value={
                                                                        item.value
                                                                    }
                                                                >
                                                                    {item.label}
                                                                </option>
                                                            ),
                                                        )}
                                                    </NativeSelect>
                                                </td>
                                                <td className="px-3 py-1">
                                                    <Input
                                                        aria-label={`${row.code}: número de suministro`}
                                                        className="h-8"
                                                        maxLength={60}
                                                        placeholder={
                                                            provider?.supply_label
                                                        }
                                                        value={
                                                            meter.supply_number
                                                        }
                                                        onChange={(event) =>
                                                            edit(
                                                                index,
                                                                'supply_number',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                    />
                                                    {error && (
                                                        <p className="mt-1 text-xs text-destructive">
                                                            {error}
                                                        </p>
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>

                        <Button disabled={form.processing}>Guardar</Button>
                    </form>
                )}
            </div>
        </>
    );
}

UtilityMeters.layout = {
    breadcrumbs: [
        { title: 'Servicios', href: readings() },
        { title: 'Medidores', href: meters() },
    ],
};
