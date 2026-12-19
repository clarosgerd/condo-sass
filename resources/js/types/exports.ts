/** J1: una exportación de la cola. */
export type ExportItem = {
    id: number;
    title: string;
    format: 'xlsx' | 'pdf';
    format_label: string;
    status: 'pending' | 'done' | 'failed';
    status_label: string;
    rows: number | null;
    created_at: string | null;
    expires_at: string | null;
};
