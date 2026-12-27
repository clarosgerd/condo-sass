import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { AttachmentsField } from '@/components/support/attachments-field';
import { Field } from '@/components/tenancy/field';
import { Button } from '@/components/ui/button';

export const TEXTAREA =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm';

/** SP1 (PLT-08): responder en un pedido, con capturas. */
export function ReplyForm({
    action,
    label,
    hint,
    maxFiles,
    maxKb,
}: {
    action: string;
    label: string;
    hint?: string;
    maxFiles: number;
    maxKb: number;
}) {
    const form = useForm<{ body: string; attachments: File[] }>({
        body: '',
        attachments: [],
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(action, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <form
            onSubmit={submit}
            className="space-y-4 rounded-xl border p-4"
            data-form="reply"
        >
            <Field id="body" label={label} hint={hint} error={form.errors.body}>
                <textarea
                    id="body"
                    rows={5}
                    maxLength={5000}
                    className={TEXTAREA}
                    value={form.data.body}
                    onChange={(event) =>
                        form.setData('body', event.target.value)
                    }
                    required
                />
            </Field>
            <AttachmentsField
                files={form.data.attachments}
                onChange={(files) => form.setData('attachments', files)}
                errors={form.errors}
                maxFiles={maxFiles}
                maxKb={maxKb}
            />
            <Button type="submit" disabled={form.processing}>
                Enviar
            </Button>
        </form>
    );
}
