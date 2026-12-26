/** LF1 (ACC-19): un aviso de perdidos y encontrados. */
export type LostFoundPost = {
    id: number;
    kind: 'lost' | 'found';
    kind_label: string;
    subject: 'pet' | 'child' | 'object';
    subject_label: string;
    title: string;
    description: string | null;
    place: string | null;
    /** Solo si quien publicó eligió mostrarla. */
    unit: string | null;
    /** Quien publicó: solo para portería y la administración. */
    user: string | null;
    mine: boolean;
    status: 'open' | 'resolved';
    status_label: string;
    resolution: string | null;
    created_at: string | null;
    resolved_at: string | null;
    photo_url: string | null;
    can: { resolve: boolean; remove: boolean };
};
