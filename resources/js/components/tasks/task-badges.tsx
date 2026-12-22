import { Badge } from '@/components/ui/badge';
import { formatDate } from '@/lib/format';
import type { TaskRow } from '@/types';

export function TaskStatusBadge({
    task,
}: {
    task: Pick<TaskRow, 'status' | 'status_label'>;
}) {
    return (
        <Badge
            variant={
                task.status === 'done'
                    ? 'default'
                    : task.status === 'new'
                      ? 'outline'
                      : 'secondary'
            }
        >
            {task.status_label}
        </Badge>
    );
}

/** La fecha límite: vencida en rojo, próxima en amarillo, y siempre con la palabra. */
export function TaskDueDate({
    task,
}: {
    task: Pick<TaskRow, 'due_date' | 'overdue' | 'due_soon'>;
}) {
    if (task.due_date === null) {
        return <span className="text-muted-foreground">Sin fecha</span>;
    }

    return (
        <span
            className={
                task.overdue
                    ? 'font-medium text-destructive'
                    : task.due_soon
                      ? 'font-medium text-amber-700 dark:text-amber-400'
                      : ''
            }
        >
            {formatDate(task.due_date)}
            {task.overdue ? ' · vencida' : task.due_soon && ' · pronto'}
        </span>
    );
}
