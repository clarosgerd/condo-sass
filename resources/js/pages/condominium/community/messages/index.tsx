import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Fragment, useState } from 'react';
import { toast } from 'sonner';
import { MessageTemplateDialog } from '@/components/community/message-template-dialog';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useClipboard } from '@/hooks/use-clipboard';
import { formatLongDay } from '@/lib/format';
import { fillIn, placeholders, plainText, whatsappUrl } from '@/lib/whatsapp';
import { edit as bankAccount } from '@/routes/condominium/billing/bank-account';
import { store as storeAnnouncement } from '@/routes/condominium/community/announcements';
import { destroy, index } from '@/routes/condominium/community/messages';
import type { MessageTemplate } from '@/types';

/** Se completan solos, pero se pueden cambiar: el aviso puede ser de otro mes. */
const EDITABLE = ['mes'];

const BANK_DATA = ['banco', 'cuenta', 'titular', 'nit'];

/**
 * Mensajes para WhatsApp: elegir uno, completar lo que va entre corchetes y abrir WhatsApp con el
 * texto listo.
 */
export default function Messages({
    templates,
    known,
    blocks,
    body_max,
}: {
    templates: MessageTemplate[];
    known: Record<string, string>;
    blocks: string[];
    body_max: number;
}) {
    const [selected, setSelected] = useState<number | null>(
        templates[0]?.id ?? null,
    );
    const template =
        templates.find((item) => item.id === selected) ?? templates[0];
    const topics = [...new Set(templates.map((item) => item.topic))];

    return (
        <>
            <Head title="Mensajes para WhatsApp" />

            <div className="max-w-5xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Mensajes para WhatsApp"
                        description="Elegí un mensaje, completá los datos y abrí WhatsApp con el texto listo. Ahí elegís el grupo o la persona y tocás Enviar."
                    />
                    <MessageTemplateDialog
                        topics={topics}
                        bodyMax={body_max}
                        trigger={
                            <Button variant="outline">
                                <Plus />
                                Nuevo mensaje
                            </Button>
                        }
                    />
                </div>

                {template === undefined ? (
                    <p className="text-sm text-muted-foreground">
                        No hay mensajes guardados. Agregá el primero.
                    </p>
                ) : (
                    <>
                        <Field id="template" label="Mensaje">
                            <NativeSelect
                                id="template"
                                value={String(template.id)}
                                onChange={(event) =>
                                    setSelected(Number(event.target.value))
                                }
                            >
                                {topics.map((topic) => (
                                    <optgroup key={topic} label={topic}>
                                        {templates
                                            .filter(
                                                (item) => item.topic === topic,
                                            )
                                            .map((item) => (
                                                <option
                                                    key={item.id}
                                                    value={item.id}
                                                >
                                                    {item.title}
                                                </option>
                                            ))}
                                    </optgroup>
                                ))}
                            </NativeSelect>
                        </Field>

                        <Composer
                            // Otro mensaje, o el mismo con el texto editado: se empieza de nuevo.
                            key={`${template.id}:${template.body}`}
                            template={template}
                            known={known}
                            blocks={blocks}
                            topics={topics}
                            bodyMax={body_max}
                        />
                    </>
                )}
            </div>
        </>
    );
}

function Composer({
    template,
    known,
    blocks,
    topics,
    bodyMax,
}: {
    template: MessageTemplate;
    known: Record<string, string>;
    blocks: string[];
    topics: string[];
    bodyMax: number;
}) {
    const [values, setValues] = useState<Record<string, string>>({});
    const [, copy] = useClipboard();
    const names = placeholders(template.body);
    const asked = names.filter(
        (name) => known[name] === undefined || EDITABLE.includes(name),
    );
    const text = fillIn(template.body, { ...known, ...values });
    const missing = placeholders(text).filter((name) => asked.includes(name));

    const set = (name: string, value: string) =>
        setValues((current) => ({ ...current, [name]: value }));

    const copyText = async () => {
        if (await copy(text)) {
            toast.success('Mensaje copiado.');
        } else {
            toast.info('El navegador no deja copiar: abrí WhatsApp directo.');
        }
    };

    return (
        <div className="grid items-start gap-6 md:grid-cols-2">
            <section className="space-y-4">
                {asked.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Este mensaje no pide datos: ya está listo.
                    </p>
                ) : (
                    asked.map((name) => (
                        <PlaceholderField
                            key={name}
                            name={name}
                            initial={known[name]}
                            blocks={blocks}
                            onChange={(value) => set(name, value)}
                        />
                    ))
                )}

                {asked.some((name) => BANK_DATA.includes(name)) && (
                    <p className="rounded-md border bg-muted/40 p-3 text-sm text-muted-foreground">
                        Cargá una vez la{' '}
                        <Link href={bankAccount()} className="underline">
                            cuenta bancaria
                        </Link>{' '}
                        y estos datos se completan solos.
                    </p>
                )}

                <div className="flex flex-wrap gap-2">
                    <MessageTemplateDialog
                        template={template}
                        topics={topics}
                        bodyMax={bodyMax}
                        trigger={
                            <Button variant="outline" size="sm">
                                Editar mensaje
                            </Button>
                        }
                    />
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => {
                            if (
                                confirm(
                                    `¿Borrar el mensaje "${template.title}"?`,
                                )
                            ) {
                                router.delete(destroy(template.id).url, {
                                    preserveScroll: true,
                                });
                            }
                        }}
                    >
                        Borrar
                    </Button>
                </div>
            </section>

            <section className="space-y-3">
                <h2 className="text-sm font-medium">Así queda</h2>
                <div
                    data-preview
                    className="rounded-lg border bg-muted/40 p-4 text-sm leading-relaxed break-words whitespace-pre-line"
                >
                    <Formatted text={text} />
                </div>

                {missing.length > 0 && (
                    <p className="text-sm text-muted-foreground">
                        Falta completar: {missing.join(', ')}.
                    </p>
                )}

                <div className="grid gap-2 sm:grid-cols-2">
                    {missing.length > 0 ? (
                        <Button disabled>Abrir WhatsApp</Button>
                    ) : (
                        <Button asChild>
                            <a
                                href={whatsappUrl(text)}
                                target="_blank"
                                rel="noreferrer"
                            >
                                Abrir WhatsApp
                            </a>
                        </Button>
                    )}
                    <Button
                        variant="outline"
                        disabled={missing.length > 0}
                        onClick={() => void copyText()}
                    >
                        Copiar texto
                    </Button>
                    <Button
                        variant="outline"
                        className="sm:col-span-2"
                        disabled={missing.length > 0}
                        onClick={() =>
                            router.post(storeAnnouncement().url, {
                                title: `${template.topic}: ${template.title}`,
                                body: plainText(text),
                                audience: 'all',
                                audience_value: '',
                            })
                        }
                    >
                        Pasar a comunicado
                    </Button>
                </div>
                <p className="text-xs text-muted-foreground">
                    «Pasar a comunicado» guarda un borrador: lo revisás y, al
                    publicarlo, avisa a cada residente. En los mensajes para un
                    grupo no pongas deudas ni datos de una persona.
                </p>
            </section>
        </div>
    );
}

/** La fecha y la hora se eligen; los bloques se marcan; lo demás se escribe. */
function PlaceholderField({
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
function Formatted({ text }: { text: string }) {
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

Messages.layout = {
    breadcrumbs: [{ title: 'Mensajes para WhatsApp', href: index() }],
};
