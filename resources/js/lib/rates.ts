/**
 * E3: el mismo cálculo que App\Modules\Billing\Support\RateCalculator, para la vista previa del
 * formulario. Montos en centavos, sin float: la alícuota se escala a entero (100 % = 10.000.000)
 * y el producto se hace con BigInt.
 */

export type RateMethod = 'fixed' | 'aliquot' | 'by_type';

/** "1250,5" o "1250.5" → 125050; null si no es un monto válido. */
export function toMinor(input: string): number | null {
    const value = input.trim().replace(',', '.');

    if (!/^\d{1,9}(\.\d{1,2})?$/.test(value)) {
        return null;
    }

    const [whole, cents = ''] = value.split('.');

    return Number(whole) * 100 + Number(cents.padEnd(2, '0'));
}

/** 125050 → "1250.50", para un campo. */
export function toInput(minor: number): string {
    return `${Math.trunc(minor / 100)}.${String(minor % 100).padStart(2, '0')}`;
}

export function aliquotShare(total: number, aliquot: string): number {
    const [whole, decimals = ''] = aliquot.split('.');
    const scaled =
        BigInt(whole) * 100000n + BigInt(decimals.slice(0, 5).padEnd(5, '0'));

    return Number((BigInt(total) * scaled + 5000000n) / 10000000n);
}

export function amountFor(
    method: RateMethod,
    amount: number | null,
    amountsByType: Record<string, number | null>,
    unit: { type: string; aliquot: string | null },
): number | null {
    if (method === 'fixed') {
        return amount;
    }

    if (method === 'by_type') {
        return amountsByType[unit.type] ?? null;
    }

    return amount === null || unit.aliquot === null
        ? null
        : aliquotShare(amount, unit.aliquot);
}

/** "2026-12" → "12/2026". */
export function monthLabel(month: string): string {
    const [year, number] = month.split('-');

    return `${number}/${year}`;
}
