import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime } from '@/lib/format';
import { index, show } from '@/routes/condominium/community/announcements';
import type { AnnouncementFeedItem, Paginated } from '@/types';

export default function AnnouncementsFeed({
    announcements,
}: {
    announcements: Paginated<AnnouncementFeedItem>;
}) {
    const { tenant } = useTenant();

    return (
        <>
            <Head title="Comunicados" />

            <div className="max-w-3xl space-y-6 p-4">
                <Heading
                    title="Comunicados"
                    description="Lo que publicó la administración para vos."
                />

                {announcements.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Todavía no hay comunicados.
                    </p>
                ) : (
                    <ul className="space-y-3">
                        {announcements.data.map((item) => (
                            <li key={item.id}>
                                <Link
                                    href={show(item.id)}
                                    className="block space-y-1 rounded-lg border p-4 text-sm transition-colors hover:bg-muted/50"
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <p
                                            className={
                                                item.read
                                                    ? 'font-medium'
                                                    : 'font-semibold'
                                            }
                                        >
                                            {item.title}
                                        </p>
                                        {!item.read && <Badge>Nuevo</Badge>}
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        {formatDateTime(
                                            item.published_at,
                                            tenant?.timezone,
                                        )}
                                    </p>
                                    <p className="whitespace-pre-line text-muted-foreground">
                                        {item.excerpt}
                                    </p>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}

                {announcements.last_page > 1 && (
                    <div className="flex justify-between">
                        <Button
                            variant="outline"
                            disabled={announcements.prev_page_url === null}
                            asChild={announcements.prev_page_url !== null}
                        >
                            {announcements.prev_page_url === null ? (
                                <span>Más nuevos</span>
                            ) : (
                                <Link href={announcements.prev_page_url}>
                                    Más nuevos
                                </Link>
                            )}
                        </Button>
                        <Button
                            variant="outline"
                            disabled={announcements.next_page_url === null}
                            asChild={announcements.next_page_url !== null}
                        >
                            {announcements.next_page_url === null ? (
                                <span>Más viejos</span>
                            ) : (
                                <Link href={announcements.next_page_url}>
                                    Más viejos
                                </Link>
                            )}
                        </Button>
                    </div>
                )}
            </div>
        </>
    );
}

AnnouncementsFeed.layout = {
    breadcrumbs: [{ title: 'Comunicados', href: index() }],
};
