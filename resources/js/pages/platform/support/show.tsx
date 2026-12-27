import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Conversation } from '@/components/support/conversation';
import { ReplyForm } from '@/components/support/reply-form';
import { TicketBadges } from '@/components/support/ticket-badges';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { index, reply, update } from '@/routes/platform/support';
import type { SupportChoice, SupportTicketDetail } from '@/types';

/**
 * SP1 (PLT-08): un pedido visto por el soporte: la conversación, desde dónde y con qué navegador se
 * abrió, y el estado y la prioridad.
 */
export default function PlatformSupportShow({
    ticket,
    statuses,
    priorities,
    max_files,
    max_kb,
}: {
    ticket: SupportTicketDetail;
    statuses: SupportChoice[];
    priorities: SupportChoice[];
    max_files: number;
    max_kb: number;
}) {
    return (
        <>
            <Head title={`Pedido #${ticket.id}`} />

            <div className="max-w-4xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={`#${ticket.id} · ${ticket.subject}`}
                        description={`${ticket.kind_label} · ${ticket.organization}`}
                    />
                    <TicketBadges ticket={ticket} />
                </div>

                <dl
                    className="grid gap-x-4 gap-y-1 rounded-lg border p-4 text-sm sm:grid-cols-[auto_1fr]"
                    data-context
                >
                    <dt className="text-muted-foreground">Abrió</dt>
                    <dd className="break-words">
                        {ticket.opened_by ?? '—'}
                        {ticket.opener_email && ` · ${ticket.opener_email}`}
                        {ticket.created_at &&
                            ` · ${formatDateTime(ticket.created_at)}`}
                    </dd>
                    <dt className="text-muted-foreground">Condominio</dt>
                    <dd>{ticket.condominium ?? '—'}</dd>
                    <dt className="text-muted-foreground">Página</dt>
                    <dd className="break-all">{ticket.page_url ?? '—'}</dd>
                    <dt className="text-muted-foreground">Navegador</dt>
                    <dd className="break-all text-muted-foreground">
                        {ticket.user_agent ?? '—'}
                    </dd>
                    {ticket.resolved_at && (
                        <>
                            <dt className="text-muted-foreground">Resuelto</dt>
                            <dd>{formatDateTime(ticket.resolved_at)}</dd>
                        </>
                    )}
                </dl>

                <StatusForm
                    ticket={ticket}
                    statuses={statuses}
                    priorities={priorities}
                />

                <Conversation messages={ticket.messages} />

                <ReplyForm
                    action={reply(ticket.id).url}
                    label="Responder"
                    hint="Le llega a la administradora por correo. Si estaba abierto, pasa a «en curso»."
                    maxFiles={max_files}
                    maxKb={max_kb}
                />
            </div>
        </>
    );
}

function StatusForm({
    ticket,
    statuses,
    priorities,
}: {
    ticket: SupportTicketDetail;
    statuses: SupportChoice[];
    priorities: SupportChoice[];
}) {
    const form = useForm({
        status: ticket.status as string,
        priority: ticket.priority as string,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(update(ticket.id).url, { preserveScroll: true });
    };

    return (
        <form
            onSubmit={submit}
            className="flex flex-wrap items-end gap-4 rounded-lg border p-4"
            data-form="status"
        >
            <Field id="status" label="Estado" error={form.errors.status}>
                <NativeSelect
                    id="status"
                    value={form.data.status}
                    onChange={(event) =>
                        form.setData('status', event.target.value)
                    }
                >
                    {statuses.map((choice) => (
                        <option key={choice.value} value={choice.value}>
                            {choice.label}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <Field id="priority" label="Prioridad" error={form.errors.priority}>
                <NativeSelect
                    id="priority"
                    value={form.data.priority}
                    onChange={(event) =>
                        form.setData('priority', event.target.value)
                    }
                >
                    {priorities.map((choice) => (
                        <option key={choice.value} value={choice.value}>
                            {choice.label}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <Button
                type="submit"
                variant="outline"
                disabled={form.processing || !form.isDirty}
            >
                Guardar
            </Button>
        </form>
    );
}

PlatformSupportShow.layout = {
    breadcrumbs: [{ title: 'Soporte', href: index() }],
};
