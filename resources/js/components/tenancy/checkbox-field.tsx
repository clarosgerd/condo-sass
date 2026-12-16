import { Label } from '@/components/ui/label';

/** Casilla nativa: marcada envía "1"; sin marcar no viaja y el servidor la toma como falsa. */
export function CheckboxField({
    id,
    label,
    hint,
    defaultChecked,
    disabled,
}: {
    id: string;
    label: string;
    hint?: string;
    defaultChecked?: boolean;
    disabled?: boolean;
}) {
    return (
        <div className="flex items-start gap-3">
            <input
                id={id}
                name={id}
                type="checkbox"
                value="1"
                defaultChecked={defaultChecked}
                disabled={disabled}
                className="mt-0.5 size-4 rounded border-input accent-primary"
            />
            <div className="grid gap-0.5">
                <Label htmlFor={id}>{label}</Label>
                {hint && (
                    <p className="text-xs text-muted-foreground">{hint}</p>
                )}
            </div>
        </div>
    );
}
