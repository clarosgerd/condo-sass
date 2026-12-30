import { Fragment, useState } from 'react';
import { Field } from '@/components/tenancy/field';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatLongDay } from '@/lib/format';

/*
 * Lo que comparten los mensajes para WhatsApp (WA1) y compartir una tarea (TW2): los datos entre
 * corchetes y la vista previa.
 */

/** La fecha y la hora se eligen; los bloques se marcan; lo demás se escribe. */
export function PlaceholderField({
    name,
    initial,
    blocks,
    onChange,
}: {
    name: string;
    initial?: string;
    blocks: string[];
    onChange: (value: string) => void;
}) {
    const label = name.charAt(0).toUpperCase() + name.slice(1);
    const id = `data-${name.replace(/[^a-z0-9]+/g, '-')}`;

    if (name === 'bloques' && blocks.length > 0) {
        return <BlocksField id={id} blocks={blocks} onChange={onChange} />;
    }

    const isDate = name.startsWith('fecha');
    const isTime = name.startsWith('hora');

    return (
        <Field id={id} label={label}>
            <Input
                id={id}
                type={isDate ? 'date' : isTime ? 'time' : 'text'}
                defaultValue={initial}
                maxLength={120}
                autoComplete="off"
                onChange={(event) =>
                    onChange(
                        isDate
                            ? formatLongDay(event.target.value)
                            : event.target.value,
                    )
                }
            />
        </Field>
    );
}

function BlocksField({
    id,
    blocks,
    onChange,
}: {
    id: string;
    blocks: string[];
    onChange: (value: string) => void;
}) {
    const [chosen, setChosen] = useState<string[]>([]);

    const choose = (next: string[]) => {
        setChosen(next);
        onChange(describeBlocks(next, blocks));
    };

    return (
        <fieldset className="grid gap-2">
            <legend className="mb-2 text-sm leading-none font-medium">
                Bloques
            </legend>
            <div className="flex flex-wrap gap-x-4 gap-y-3">
                <div className="flex items-center gap-2">
                    <Checkbox
                        id={`${id}-all`}
                        checked={chosen.length === blocks.length}
                        onCheckedChange={(checked) =>
                            choose(checked === true ? blocks : [])
                        }
                    />
                    <Label htmlFor={`${id}-all`}>Todos</Label>
                </div>
                {blocks.map((block) => (
                    <div key={block} className="flex items-center gap-2">
                        <Checkbox
                            id={`${id}-${block}`}
                            checked={chosen.includes(block)}
                            onCheckedChange={(checked) =>
                                choose(
                                    blocks.filter((item) =>
                                        item === block
                                            ? checked === true
                                            : chosen.includes(item),
                                    ),
                                )
                            }
                        />
                        <Label htmlFor={`${id}-${block}`}>{block}</Label>
                    </div>
                ))}
            </div>
        </fieldset>
    );
}

/** "todos los bloques", "el bloque A" o "los bloques A, B y C". */
function describeBlocks(chosen: string[], all: string[]): string {
    if (chosen.length === 0) {
        return '';
    }

    if (chosen.length === 1) {
        return `el bloque ${chosen[0]}`;
    }

    return chosen.length === all.length
        ? 'todos los bloques'
        : `los bloques ${chosen.slice(0, -1).join(', ')} y ${chosen[chosen.length - 1]}`;
}

/** La negrita de WhatsApp, como se va a ver. */
export function Formatted({ text }: { text: string }) {
    return text
        .split(/(\*[^*\n]+\*)/)
        .map((part, position) =>
            /^\*[^*\n]+\*$/.test(part) ? (
                <strong key={position}>{part.slice(1, -1)}</strong>
            ) : (
                <Fragment key={position}>{part}</Fragment>
            ),
        );
}
