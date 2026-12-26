import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { PushDevice } from '@/components/push-device';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import type { WebPushConfig } from '@/lib/push';
import { edit, update } from '@/routes/notifications';

type Channel = 'mail' | 'push';

type TypeRow = {
    type: string;
    label: string;
    description: string;
    mail: boolean;
    push: boolean;
    has_push: boolean;
};

type Preferences = Record<string, Record<Channel, boolean>>;

export default function Notifications({
    types,
    push_enabled,
    has_devices,
    web_push,
}: {
    types: TypeRow[];
    push_enabled: boolean;
    has_devices: boolean;
    web_push: WebPushConfig | null;
}) {
    const form = useForm<{ preferences: Preferences }>({
        preferences: Object.fromEntries(
            types.map((row) => [row.type, { mail: row.mail, push: row.push }]),
        ),
    });

    const toggle = (type: string, channel: Channel, checked: boolean) =>
        form.setData('preferences', {
            ...form.data.preferences,
            [type]: { ...form.data.preferences[type], [channel]: checked },
        });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(update().url, { preserveScroll: true });
    };

    const pushHint = !push_enabled
        ? 'Las notificaciones push todavía no están activas en este servidor. Mientras tanto los avisos llegan por correo.'
        : !has_devices && !web_push
          ? 'Para recibir push, entrá a la app del condominio en tu teléfono. Lo que elijas acá vale desde ese momento.'
          : null;

    return (
        <>
            <Head title="Notificaciones" />

            <h1 className="sr-only">Notificaciones</h1>

            <form onSubmit={submit} className="space-y-6">
                <Heading
                    variant="small"
                    title="Notificaciones"
                    description="Qué avisos te llegan por correo y cuáles al teléfono. Valen en todos tus condominios."
                />

                {pushHint && (
                    <p className="rounded-md border bg-muted/40 p-3 text-sm text-muted-foreground">
                        {pushHint}
                    </p>
                )}

                {web_push && <PushDevice config={web_push} />}

                <div className="overflow-hidden rounded-md border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="p-3 font-medium">Aviso</th>
                                <th className="w-20 p-3 text-center font-medium">
                                    Correo
                                </th>
                                <th className="w-20 p-3 text-center font-medium">
                                    Push
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {types.map((row) => (
                                <tr key={row.type} className="border-t">
                                    <td className="p-3">
                                        <div className="font-medium">
                                            {row.label}
                                        </div>
                                        <div className="text-muted-foreground">
                                            {row.description}
                                        </div>
                                    </td>
                                    {(['mail', 'push'] as const).map(
                                        (channel) => (
                                            <td
                                                key={channel}
                                                className="p-3 text-center"
                                            >
                                                {channel === 'push' &&
                                                !row.has_push ? (
                                                    <span className="text-muted-foreground">
                                                        —
                                                    </span>
                                                ) : (
                                                    <Checkbox
                                                        id={`${row.type}_${channel}`}
                                                        aria-label={`${row.label}: ${channel === 'mail' ? 'correo' : 'push'}`}
                                                        checked={
                                                            form.data
                                                                .preferences[
                                                                row.type
                                                            ][channel]
                                                        }
                                                        disabled={
                                                            channel ===
                                                                'push' &&
                                                            !push_enabled
                                                        }
                                                        onCheckedChange={(
                                                            checked,
                                                        ) =>
                                                            toggle(
                                                                row.type,
                                                                channel,
                                                                checked ===
                                                                    true,
                                                            )
                                                        }
                                                    />
                                                )}
                                            </td>
                                        ),
                                    )}
                                </tr>
                            ))}
                            {/* AL1 (ACC-18): no se apagan. */}
                            <tr className="border-t" data-always="alarms">
                                <td className="p-3">
                                    <div className="font-medium">Alarmas</div>
                                    <div className="text-muted-foreground">
                                        Si atendés las alarmas (portería o
                                        administración), las que activan los
                                        residentes; si activás una, cuando la
                                        toman y la cierran. No se pueden apagar.
                                    </div>
                                </td>
                                <td className="p-3 text-center text-muted-foreground">
                                    Siempre
                                </td>
                                <td className="p-3 text-center text-muted-foreground">
                                    Siempre
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <Button type="submit" disabled={form.processing}>
                    Guardar preferencias
                </Button>
            </form>
        </>
    );
}

Notifications.layout = {
    breadcrumbs: [
        {
            title: 'Notificaciones',
            href: edit(),
        },
    ],
};
