import { useState } from 'react';
import { toast } from 'sonner';
import {
    Formatted,
    PlaceholderField,
} from '@/components/community/message-fields';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useClipboard } from '@/hooks/use-clipboard';
import { fillIn, placeholders, whatsappUrl, withLink } from '@/lib/whatsapp';
import type { TaskShare } from '@/types';

/** El dato que se completa con la tarea, pero que conviene revisar: el título puede ser largo. */
const EDITABLE = ['equipo o lugar'];

/** Sin un mensaje de «Arreglos» guardado, o si no sirve ninguno. */
const SIMPLE = 0;

/**
 * TW2 (TAR-14): compartir una tarea pública por WhatsApp. Propone el mensaje de «Arreglos» que va con
 * el estado; el enlace lleva a «Lo que se está atendiendo».
 */
export function TaskShareDialog({
    share,
    task,
}: {
    share: TaskShare;
    task: { title: string; status_label: string; location: string | null };
}) {
    const [selected, setSelected] = useState<number>(share.suggested ?? SIMPLE);
    const template = share.templates.find((item) => item.id === selected);
    const body =
        template?.body ??
        [
            `*${task.title}*`,
            `Estado: ${task.status_label}`,
            task.location ? `Lugar: ${task.location}` : null,
        ]
            .filter(Boolean)
            .join('\n');

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button>Compartir por WhatsApp</Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Compartir por WhatsApp</DialogTitle>
                    <DialogDescription>
                        Revisá el mensaje y abrí WhatsApp: ahí elegís el grupo y
                        tocás Enviar. El enlace lleva a «Lo que se está
                        atendiendo».
                    </DialogDescription>
                </DialogHeader>

                <Field id="share-template" label="Mensaje">
                    <NativeSelect
                        id="share-template"
                        value={String(selected)}
                        onChange={(event) =>
                            setSelected(Number(event.target.value))
                        }
                    >
                        {share.templates.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.title}
                            </option>
                        ))}
                        <option value={SIMPLE}>Texto simple</option>
                    </NativeSelect>
                </Field>

                <Composer
                    // Otro mensaje: se empieza de nuevo.
                    key={selected}
                    body={body}
                    known={share.known}
                    url={share.url}
                />
            </DialogContent>
        </Dialog>
    );
}

function Composer({
    body,
    known,
    url,
}: {
    body: string;
    known: Record<string, string>;
    url: string;
}) {
    const [values, setValues] = useState<Record<string, string>>({});
    const [, copy] = useClipboard();
    const asked = placeholders(body).filter(
        (name) => known[name] === undefined || EDITABLE.includes(name),
    );
    const text = fillIn(body, { ...known, ...values });
    const missing = placeholders(text).filter((name) => asked.includes(name));
    const message = withLink(text, url);

    const copyText = async () => {
        if (await copy(message)) {
            toast.success('Mensaje copiado.');
        } else {
            toast.info('El navegador no deja copiar: abrí WhatsApp directo.');
        }
    };

    return (
        <div className="space-y-4">
            {asked.map((name) => (
                <PlaceholderField
                    key={name}
                    name={name}
                    initial={known[name]}
                    blocks={[]}
                    onChange={(value) =>
                        setValues((current) => ({ ...current, [name]: value }))
                    }
                />
            ))}

            <div
                data-preview
                className="rounded-lg border bg-muted/40 p-4 text-sm leading-relaxed break-words whitespace-pre-line"
            >
                <Formatted text={message} />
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
                            href={whatsappUrl(message)}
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
            </div>
            <p className="text-xs text-muted-foreground">
                Va a un grupo: no pongas quién avisó ni datos de una persona.
            </p>
        </div>
    );
}
