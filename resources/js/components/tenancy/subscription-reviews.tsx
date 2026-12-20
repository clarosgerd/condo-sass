import { router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import AlertError from '@/components/alert-error';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import {
    apply,
    refund,
    refunded,
} from '@/routes/platform/subscriptions/reviews';

export type SubscriptionReview = {
    id: number;
    reference: string;
    payer: string | null;
    amount: number;
    paid_amount: number;
    paid_at: string;
    reason: string;
    status_label: string;
    resolution: 'applied' | 'refund' | 'refunded' | null;
    resolution_note: string | null;
    refunded_on: string | null;
    refund_reference: string | null;
};

/** X2: los pagos del plan por QR que no se registraron solos. */
export function SubscriptionReviews({
    organizationId,
    reviews,
    today,
}: {
    organizationId: number;
    reviews: SubscriptionReview[];
    today: string;
}) {
    // Otra persona lo resolvió mientras tanto.
    const stale = usePage().props.errors.intent;

    if (reviews.length === 0) {
        return null;
    }

    return (
        <section className="space-y-3">
            <Heading
                variant="small"
                title="Pagos por QR que no se registraron solos"
                description="Aplicalos a la cuenta o devolvelos desde el banco."
            />
            {stale && <AlertError errors={[stale]} />}
            <ul className="divide-y rounded-lg border text-sm">
                {reviews.map((review) => (
                    <li
                        key={`${review.id}-${review.resolution}`}
                        className="space-y-3 p-4"
                    >
                        <div className="flex flex-wrap items-start justify-between gap-2">
                            <p>
                                <span className="font-medium">
                                    Entraron {formatMoney(review.paid_amount)}
                                </span>{' '}
                                de un QR de {formatMoney(review.amount)} ·{' '}
                                {formatDateTime(review.paid_at)}
                                {review.payer && ` · ${review.payer}`}
                                <span className="block text-muted-foreground">
                                    {review.reason} · Ref. {review.reference}
                                </span>
                            </p>
                            <Badge
                                variant={
                                    review.resolution === null ||
                                    review.resolution === 'refund'
                                        ? 'destructive'
                                        : 'secondary'
                                }
                            >
                                {review.status_label}
                            </Badge>
                        </div>
                        {review.resolution_note && (
                            <p>Motivo: {review.resolution_note}</p>
                        )}
                        {review.refunded_on && (
                            <p>
                                Se devolvió el {formatDate(review.refunded_on)}
                                {review.refund_reference &&
                                    ` · Ref. ${review.refund_reference}`}
                            </p>
                        )}
                        {(review.resolution === null ||
                            review.resolution === 'refund') && (
                            <Actions
                                organizationId={organizationId}
                                review={review}
                                today={today}
                            />
                        )}
                    </li>
                ))}
            </ul>
        </section>
    );
}

function Actions({
    organizationId,
    review,
    today,
}: {
    organizationId: number;
    review: SubscriptionReview;
    today: string;
}) {
    const target = {
        organization: organizationId,
        platformIntent: review.id,
    };
    const returning = useForm({ reason: '' });
    const confirming = useForm({ refunded_on: today, reference: '' });
    const id = (name: string) => `${name}-${review.id}`;

    return (
        <div className="flex flex-wrap items-end gap-3">
            <Button
                onClick={() => {
                    if (
                        confirm(
                            `¿Aplicar ${formatMoney(review.paid_amount)} a la cuenta?`,
                        )
                    ) {
                        router.post(
                            apply(target).url,
                            {},
                            { preserveScroll: true },
                        );
                    }
                }}
            >
                Aplicar a la cuenta
            </Button>
            {review.resolution === null ? (
                <form
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        returning.post(refund(target).url, {
                            preserveScroll: true,
                        });
                    }}
                    className="flex flex-wrap items-end gap-3"
                >
                    <Field
                        id={id('reason')}
                        label="Motivo de la devolución"
                        error={returning.errors.reason}
                    >
                        <Input
                            id={id('reason')}
                            value={returning.data.reason}
                            maxLength={255}
                            onChange={(event) =>
                                returning.setData('reason', event.target.value)
                            }
                            required
                        />
                    </Field>
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={returning.processing}
                    >
                        Marcar para devolver
                    </Button>
                </form>
            ) : (
                <form
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        confirming.post(refunded(target).url, {
                            preserveScroll: true,
                        });
                    }}
                    className="flex flex-wrap items-end gap-3"
                >
                    <Field
                        id={id('refunded_on')}
                        label="Se devolvió el"
                        error={confirming.errors.refunded_on}
                    >
                        <Input
                            id={id('refunded_on')}
                            type="date"
                            max={today}
                            value={confirming.data.refunded_on}
                            onChange={(event) =>
                                confirming.setData(
                                    'refunded_on',
                                    event.target.value,
                                )
                            }
                            required
                        />
                    </Field>
                    <Field
                        id={id('reference')}
                        label="N.º de la transferencia"
                        error={confirming.errors.reference}
                    >
                        <Input
                            id={id('reference')}
                            value={confirming.data.reference}
                            maxLength={100}
                            onChange={(event) =>
                                confirming.setData(
                                    'reference',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Button
                        type="submit"
                        variant="outline"
                        disabled={confirming.processing}
                    >
                        Ya se devolvió
                    </Button>
                </form>
            )}
        </div>
    );
}
