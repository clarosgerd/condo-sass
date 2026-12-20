export type TaskStatus = 'new' | 'in_progress' | 'in_review' | 'done';

export type TaskPriority = 'low' | 'medium' | 'high';

/** R2: fila de la lista de tareas. overdue: venció y sigue abierta. due_soon: vence en estos días. */
export type TaskRow = {
    id: number;
    number: string;
    title: string;
    status: TaskStatus;
    status_label: string;
    priority: TaskPriority;
    priority_label: string;
    category: string | null;
    location: string | null;
    assignee: string | null;
    due_date: string | null;
    overdue: boolean;
    due_soon: boolean;
    created_at: string | null;
};

export type TaskDetail = TaskRow & {
    description: string | null;
    notes: string | null;
    category_kind: string | null;
    creator: string | null;
    completed_at: string | null;
    archived_at: string | null;
};

/** R3: una columna del tablero. next: el paso que sigue, si quien mira puede darlo. */
export type TaskColumn = {
    status: TaskStatus;
    label: string;
    total: number;
    tasks: (TaskRow & { next: { value: TaskStatus; label: string } | null })[];
};

export type TaskFormData = {
    id: number;
    number: string;
    title: string;
    description: string | null;
    priority: TaskPriority;
    category_id: number;
    location_id: number | null;
    assignee_id: number | null;
    due_date: string | null;
    notes: string | null;
};

/** R1: una categoría o una ubicación. kind solo en las categorías. */
export type CatalogItem = {
    id: number;
    name: string;
    is_active: boolean;
    kind?: string;
    kind_label?: string;
};
