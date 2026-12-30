import type { MessageTemplate } from './community';
import type { Option } from './tenancy';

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
    is_public: boolean;
    completed_at: string | null;
    archived_at: string | null;
    /** RC2: la recurrente de la que salió; id solo si quien mira la puede editar. */
    recurring: { label: string; id: number | null } | null;
    /** TV1: con quién más se compartió una privada; solo para quien ve todas. */
    shared_with: { staff: string[]; units: string[] } | null;
};

type TaskEntry = {
    id: number;
    user: string | null;
    created_at: string | null;
    can_delete: boolean;
};

/** S1: un archivo de la tarea. */
export type TaskAttachment = TaskEntry & {
    file_name: string;
    file_size: number;
    is_image: boolean;
};

/** S2 */
export type TaskComment = TaskEntry & { body: string };

/** S2: un cambio de la tarea, ya dicho en palabras. who vacío: lo hizo el sistema. */
export type TaskHistoryEntry = {
    id: number;
    who: string | null;
    at: string | null;
    changes: string[];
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
    is_public: boolean;
};

/** R1: una categoría o una ubicación. kind solo en las categorías. */
export type CatalogItem = {
    id: number;
    name: string;
    is_active: boolean;
    kind?: string;
    kind_label?: string;
};

/** S1: cuántos archivos, de qué tipo y de qué tamaño. */
export type FileLimits = { files: number; mimes: string; max_kb: number };

/** T1: una solicitud, para quien la envió. */
export type ResidentRequest = {
    id: number;
    title: string;
    description: string | null;
    category: string | null;
    location: string | null;
    created_at: string | null;
    status_label: string;
    archive_reason: string | null;
};

/** T1: lo que un residente ve de una tarea pública. */
export type PublicTask = {
    id: number;
    title: string;
    category_id: string;
    category: string | null;
    location: string | null;
    status: TaskStatus;
    status_label: string;
    created_at: string | null;
};

/** T2: una solicitud en la bandeja. user, solo para la administración. */
export type InboxRequest = {
    id: number;
    title: string;
    category: string | null;
    location: string | null;
    user: string | null;
    created_at: string | null;
    status_label: string;
    task: { id: number; number: string; title: string } | null;
};

/** T2: una solicitud unida a la tarea que se está viendo. */
export type LinkedRequest = {
    id: number;
    title: string;
    description: string | null;
    user: string | null;
    created_at: string | null;
    attachments: TaskAttachment[];
};

/** RC1 (TAR-12): una tarea recurrente en la lista, con su regla y la próxima fecha. */
export type RecurringTaskRow = {
    id: number;
    number: string;
    title: string;
    category: string | null;
    location: string | null;
    assignee: string | null;
    rule: string;
    lead_days: number;
    next: string | null;
    ends_on: string | null;
    is_active: boolean;
    last: {
        occurs_on: string;
        task_id: number | null;
        task_number: string | null;
    } | null;
};

export type RecurrenceFrequency = 'daily' | 'weekly' | 'monthly';

export type RecurringTaskFormData = {
    id: number;
    number: string;
    title: string;
    description: string | null;
    priority: TaskPriority;
    category_id: number;
    location_id: number | null;
    assignee_id: number | null;
    notes: string | null;
    is_public: boolean;
    frequency: RecurrenceFrequency;
    interval: number;
    weekdays: number[];
    month_day: number | null;
    starts_on: string;
    ends_on: string | null;
    lead_days: number;
};

/** TV1 (TAR-13): quién más ve una tarea privada, para el formulario. */
export type TaskViewersForm = {
    staff_ids: number[];
    unit_ids: number[];
    units: Option[];
};

/** TW2 (TAR-14): compartir una tarea pública por WhatsApp. */
export type TaskShare = {
    /** «Lo que se está atendiendo», con la tarea resaltada. */
    url: string;
    templates: MessageTemplate[];
    /** El mensaje que va con el estado de la tarea. */
    suggested: number | null;
    known: Record<string, string>;
};
