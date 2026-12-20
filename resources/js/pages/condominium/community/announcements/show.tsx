import { Head, Link, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime } from '@/lib/format';
import { whatsappUrl, withLink } from '@/lib/whatsapp';
import {
    destroy,
    edit,
    index,
    publish,
    show,
} from '@/routes/condominium/community/announcements';
import type { AnnouncementDetail, AnnouncementReader } from '@/types';

export default function AnnouncementShow({
    announcement,
    readers,
    audience_preview,
    share_url,
    can,
}: {
    announcement: AnnouncementDetail;
    readers: AnnouncementReader[] | null;
    audience_preview: number | null;
    share_url: string;
    can: { update: boolean; publish: boolean; delete: boolean };
}) {
    const { tenant } = useTenant();
    const timezone = tenant?.timezone;

    const doPublish = () => {
        if (
            confirm(
                `¿Publicar "${announcement.title}"? Se manda un correo a ${audience_preview ?? 0} ${audience_preview === 1 ? 'persona' : 'personas'} y no se puede deshacer.`,
            )
        ) {
            router.post(publish(announcement.id).url);
        }
    };

    const doDelete = () => {
        if (confirm(`¿Borrar "${announcement.title}"?`)) {
            router.delete(destroy(announcement.id).url);
        }
    };

    const read =
        readers?.filter((reader) => reader.read_at !== null).length ?? 0;

    return (
        <>
            <Head title={announcement.title} />

            <div className="max-w-3xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={announcement.title}
                        description={
                            announcement.published_at === null
                                ? `Borrador · para ${announcement.audience_label}`
                                : `Publicado el ${formatDateTime(announcement.published_at, timezone)}${can.update ? ` · para ${announcement.audience_label}` : ''}`
                        }
                    />
                    {(can.update || can.delete) && (
                        <div className="flex flex-wrap gap-2">
                            {can.update &&
                                announcement.published_at !== null && (
                                    <Button asChild>
                                        <a
                                            href={whatsappUrl(
                                                withLink(
                                                    `*${announcement.title}*\n\n${announcement.body}`,
                                                    share_url,
                                                ),
                                            )}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            Compartir por WhatsApp
                                        </a>
                                    </Button>
                                )}
                            {can.update && (
                                <Button variant="outline" asChild>
                                    <Link href={edit(announcement.id)}>
                                        Editar
                                    </Link>
                                </Button>
                            )}
                            {can.delete && (
                                <Button variant="outline" onClick={doDelete}>
                                    Borrar
                                </Button>
                            )}
                            {can.publish && (
                                <Button onClick={doPublish}>Publicar</Button>
                            )}
                        </div>
                    )}
                </div>

                {audience_preview !== null && (
                    <p className="rounded-lg border border-dashed p-3 text-sm text-muted-foreground">
                        Si lo publicás hoy, le llega a {audience_preview}{' '}
                        {audience_preview === 1 ? 'persona' : 'personas'}.
                    </p>
                )}

                <article className="rounded-lg border p-4 text-sm leading-relaxed whitespace-pre-line">
                    {announcement.body}
                </article>

                {readers !== null && (
                    <section className="space-y-3">
                        <Heading
                            variant="small"
                            title={`Lecturas: ${read} de ${readers.length}`}
                            description="La audiencia de hoy. Cuenta cuando abren el comunicado."
                        />
                        <ul className="divide-y rounded-lg border text-sm">
                            {readers.map((reader, i) => (
                                <li
                                    key={i}
                                    className="flex items-center justify-between gap-3 px-4 py-2"
                                >
                                    <span>{reader.name}</span>
                                    {reader.read_at === null ? (
                                        <Badge variant="outline">
                                            Sin leer
                                        </Badge>
                                    ) : (
                                        <span className="text-muted-foreground">
                                            {formatDateTime(
                                                reader.read_at,
                                                timezone,
                                            )}
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

AnnouncementShow.layout = (props: { announcement: AnnouncementDetail }) => ({
    breadcrumbs: [
        { title: 'Comunicados', href: index() },
        { title: props.announcement.title, href: show(props.announcement.id) },
    ],
});
