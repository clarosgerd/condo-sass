import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field } from '@/components/tenancy/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/format';
import { destroy, store } from '@/routes/condominium/billing/bank-account/qr';
import type { CollectionQr } from '@/types';

/** Bloque U: la administración sube el QR que generó en su banco y hasta cuándo vale. */
export function CollectionQrForm({
    qr,
    maxKb,
    today,
}: {
    qr: CollectionQr | null;
    maxKb: number;
    today: string;
}) {
    const form = useForm<{ image: File | null; expires_on: string }>({
        image: null,
        expires_on: qr?.expires_on ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store().url, { preserveScroll: true, forceFormData: true });
    };

    return (
        <section className="max-w-3xl space-y-4">
            <Heading
                variant="small"
                title="QR de cobro"
                description="Si tu banco te dio un QR, subí la imagen: los residentes lo ven en “Mis pagos”, pagan y suben el comprobante. Vos aprobás cada pago."
            />

            {qr && (
                <div className="flex flex-wrap items-start gap-4">
                    <img
                        src={qr.url}
                        alt="QR de cobro del condominio"
                        className="w-48 rounded-lg border bg-white p-2"
                    />
                    <div className="space-y-2 text-sm">
                        {qr.expired ? (
                            <>
                                <Badge variant="destructive">Vencido</Badge>
                                <p>
                                    Venció el {formatDate(qr.expires_on)}: los
                                    residentes no lo ven. Subí uno nuevo.
                                </p>
                            </>
                        ) : (
                            <p>
                                {qr.expires_on
                                    ? `Vale hasta el ${formatDate(qr.expires_on)}. Te avisamos una semana antes.`
                                    : 'Sin vencimiento cargado.'}
                            </p>
                        )}
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => {
                                if (
                                    confirm(
                                        '¿Quitar el QR? Los residentes van a ver solo la cuenta bancaria.',
                                    )
                                ) {
                                    router.delete(destroy().url, {
                                        preserveScroll: true,
                                    });
                                }
                            }}
                        >
                            Quitar QR
                        </Button>
                    </div>
                </div>
            )}

            <form onSubmit={submit} className="space-y-4">
                <div className="grid gap-6 sm:grid-cols-2">
                    <Field
                        id="image"
                        label={qr ? 'Cambiar la imagen' : 'Imagen del QR'}
                        hint={`JPG, PNG o WebP, hasta ${Math.round(maxKb / 1024)} MB.`}
                        error={form.errors.image}
                    >
                        <Input
                            id="image"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            onChange={(event) =>
                                form.setData(
                                    'image',
                                    event.target.files?.[0] ?? null,
                                )
                            }
                            required={qr === null}
                        />
                    </Field>
                    <Field
                        id="expires_on"
                        label="Vale hasta"
                        hint="Mirá la fecha en la app de tu banco. Vacío: no vence."
                        error={form.errors.expires_on}
                    >
                        <Input
                            id="expires_on"
                            type="date"
                            min={today}
                            value={form.data.expires_on}
                            onChange={(event) =>
                                form.setData('expires_on', event.target.value)
                            }
                        />
                    </Field>
                </div>
                <p className="text-sm text-muted-foreground">
                    Antes de guardar, escaneá el QR con tu teléfono y confirmá
                    que el titular sea el condominio.
                </p>
                <Button type="submit" disabled={form.processing}>
                    Guardar QR
                </Button>
            </form>
        </section>
    );
}
