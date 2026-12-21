/** RS1: un área común con sus reglas. Las horas van en la hora del condominio (HH:MM). */
export type Amenity = {
    id: number;
    name: string;
    description: string | null;
    photo_url: string | null;
    is_active: boolean;
    days: number[];
    opens_at: string | null;
    closes_at: string | null;
    min_minutes: number;
    max_minutes: number;
    min_notice_hours: number;
    max_advance_days: number;
    monthly_limit: number | null;
    requires_approval: boolean;
    schedule: string;
};
