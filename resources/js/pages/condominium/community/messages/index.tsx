import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    Formatted,
    PlaceholderField,
} from '@/components/community/message-fields';
import { MessageTemplateDialog } from '@/components/community/message-template-dialog';
import { Field } from '@/components/tenancy/field';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { fillIn, placeholders, plainText, whatsappUrl } from '@/lib/whatsapp';
import { edit as bankAccount } from '@/routes/condominium/billing/bank-account';
import { index as debts } from '@/routes/condominium/billing/debts';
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
    // WP1: el recordatorio de deuda se completa con los datos de cada vivienda y se abre desde el
    // estado de deudas: acá solo se edita.
    const perUnit = template.key === 'debt_reminder';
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
                {perUnit ? (
                    <p className="rounded-md border bg-muted/40 p-3 text-sm text-muted-foreground">
                        Este mensaje va a una persona: se completa con la deuda
                        de cada vivienda y se abre desde{' '}
                        <Link href={debts()} className="underline">
                            Estado de deudas
                        </Link>
                        , con el botón WhatsApp de la vivienda. Acá podés
                        cambiar el texto: [nombre], [vivienda], [vencido],
                        [meses], [multas] y [deuda total] los pone el sistema.
                    </p>
                ) : asked.length === 0 ? (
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
                    {!perUnit && (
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
                    )}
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

                {!perUnit && missing.length > 0 && (
                    <p className="text-sm text-muted-foreground">
                        Falta completar: {missing.join(', ')}.
                    </p>
                )}

                {!perUnit && (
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
                )}
                {!perUnit && (
                    <p className="text-xs text-muted-foreground">
                        «Pasar a comunicado» guarda un borrador: lo revisás y,
                        al publicarlo, avisa a cada residente. En los mensajes
                        para un grupo no pongas deudas ni datos de una persona.
                    </p>
                )}
            </section>
        </div>
    );
}

Messages.layout = {
    breadcrumbs: [{ title: 'Mensajes para WhatsApp', href: index() }],
};
