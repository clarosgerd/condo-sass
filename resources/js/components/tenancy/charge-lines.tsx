import type { SubscriptionChargeLine } from '@/types';

/** PL2: el detalle de un cobro mensual de la plataforma: el plan y el uso por condominio. */
export function ChargeLines({ lines }: { lines: SubscriptionChargeLine[] }) {
    if (lines.length <= 1 && !lines[0]?.detail) {
        return null;
    }

    return (
        <ul className="mt-1 space-y-0.5 text-xs whitespace-normal text-muted-foreground">
            {lines.map((line, index) => (
                <li key={index} className="flex justify-between gap-4">
                    <span>
                        {line.description}
                        {line.detail && ` · ${line.detail}`}
                    </span>
                    <span className="whitespace-nowrap">{line.amount}</span>
                </li>
            ))}
        </ul>
    );
}
