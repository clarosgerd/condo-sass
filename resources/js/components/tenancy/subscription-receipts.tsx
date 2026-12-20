import { router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import AlertError from '@/components/alert-error';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import {
    approve,
    reject,
    show,
} from '@/routes/platform/subscriptions/receipts';

export type SubscriptionReceiptRow = {
    id: number;
    paid_on: string;
    amount: string;
    reference: string | null;
    receipt_name: string;
    submitter: string | null;
    status: 'pending' | 'approved' | 'rejected';
    status_label: string;
    reject_reason: string | null;
};

/** X3: las transferencias que avisó la administradora. */
export function SubscriptionReceipts({
    organizationId,
    receipts,
}: {
    organizationId: number;
    receipts: SubscriptionReceiptRow[];
}) {
    const stale = usePage().props.errors.receipt;

    if (receipts.length === 0) {
        return null;
    }

    return (
        <section className="space-y-3">
            <Heading
                variant="small"
                title="Transferencias avisadas"
                description="Compará con el extracto del banco. Aprobada, pasa a ser un pago."
            />
            {stale && <AlertError errors={[stale]} />}
            <ul className="divide-y rounded-lg border text-sm">
                {receipts.map((receipt) => (
                    <li
                        key={`${receipt.id}-${receipt.status}`}
                        className="space-y-3 p-4"
                    >
                        <div className="flex flex-wrap items-start justify-between gap-2">
                            <p>
                                <span className="font-medium">
                                    {receipt.amount}
                                </span>{' '}
                                del {formatDate(receipt.paid_on)}
                                {receipt.submitter && ` · ${receipt.submitter}`}
                                {receipt.reference &&
                                    ` · Ref. ${receipt.reference}`}
                                <a
                                    href={
                                        show({
                                            organization: organizationId,
                                            receipt: receipt.id,
                                        }).url
                                    }
                                    className="block text-muted-foreground hover:underline"
                                >
                                    {receipt.receipt_name}
                                </a>
                            </p>
                            <Badge
                                variant={
                                    receipt.status === 'pending'
                                        ? 'destructive'
                                        : 'secondary'
                                }
                            >
                                {receipt.status_label}
                            </Badge>
                        </div>
                        {receipt.reject_reason && (
                            <p>Motivo: {receipt.reject_reason}</p>
                        )}
                        {receipt.status === 'pending' && (
                            <Review
                                organizationId={organizationId}
                                receipt={receipt}
                            />
                        )}
                    </li>
                ))}
            </ul>
        </section>
    );
}

function Review({
    organizationId,
    receipt,
}: {
    organizationId: number;
    receipt: SubscriptionReceiptRow;
}) {
    const target = { organization: organizationId, receipt: receipt.id };
    const form = useForm({ reason: '' });

    return (
        <div className="flex flex-wrap items-end gap-3">
            <Button
                onClick={() => {
                    if (confirm(`¿Aprobar ${receipt.amount}?`)) {
                        router.post(
                            approve(target).url,
                            {},
                            { preserveScroll: true },
                        );
                    }
                }}
            >
                Aprobar
            </Button>
            <form
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    form.post(reject(target).url, { preserveScroll: true });
                }}
                className="flex flex-wrap items-end gap-3"
            >
                <Field
                    id={`reject-${receipt.id}`}
                    label="Motivo del rechazo"
                    error={form.errors.reason}
                >
                    <Input
                        id={`reject-${receipt.id}`}
                        value={form.data.reason}
                        maxLength={255}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                        required
                    />
                </Field>
                <Button
                    type="submit"
                    variant="outline"
                    disabled={form.processing}
                >
                    Rechazar
                </Button>
            </form>
        </div>
    );
}
