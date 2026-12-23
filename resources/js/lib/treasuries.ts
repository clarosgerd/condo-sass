/** CJ1: las cajas para los formularios y cuál se propone según la forma de pago. */
export type TreasuryOption = {
    id: number;
    name: string;
    kind: 'cash' | 'bank';
};

export type TreasuryForms = {
    options: TreasuryOption[];
    proposed: { cash: number; other: number };
};

/** Efectivo → caja de efectivo; lo demás → la cuenta de cobro (la misma regla que el servidor). */
export function proposeTreasury(forms: TreasuryForms, method: string): number {
    return method === 'cash' ? forms.proposed.cash : forms.proposed.other;
}
