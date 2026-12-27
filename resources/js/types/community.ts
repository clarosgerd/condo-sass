/** I2: un comunicado. published_at null: borrador. */
export type Announcement = {
    id: number;
    title: string;
    audience: 'all' | 'block' | 'role';
    audience_value: string | null;
    audience_label: string;
    published_at: string | null;
};

/** I2: fila de la lista de la administración. audience_size: a cuántos llega hoy (solo publicados). */
export type AnnouncementAdminRow = Announcement & {
    reads: number;
    audience_size: number | null;
};

/** I2: un comunicado en la lista de quien lo lee. */
export type AnnouncementFeedItem = Announcement & {
    excerpt: string;
    read: boolean;
};

/** I2: un comunicado abierto. */
export type AnnouncementDetail = Announcement & {
    body: string;
    author: string | null;
};

/** I2: quién de la audiencia lo leyó. */
export type AnnouncementReader = {
    name: string;
    read_at: string | null;
};

/** Un mensaje común para WhatsApp. Lo que va entre corchetes se completa al usarlo. */
export type MessageTemplate = {
    id: number;
    /** WP1: los que usa el sistema (debt_reminder); se editan, no se borran. */
    key?: string | null;
    topic: string;
    title: string;
    body: string;
};

/** I3: un documento. roles, roles_label y uploader solo para la administración. */
export type CommunityDocument = {
    id: number;
    title: string;
    category: 'rules' | 'minutes' | 'financial' | 'other';
    category_label: string;
    file_name: string;
    mime_type: string;
    file_size: number;
    created_at: string | null;
    roles?: string[];
    roles_label?: string[];
    uploader?: string | null;
};
