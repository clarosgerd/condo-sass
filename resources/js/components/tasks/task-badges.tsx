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

/** La fecha límite; si venció y sigue abierta, en rojo y con la palabra. */
export function TaskDueDate({
    task,
}: {
    task: Pick<TaskRow, 'due_date' | 'overdue'>;
}) {
    if (task.due_date === null) {
        return <span className="text-muted-foreground">Sin fecha</span>;
    }

    return (
        <span className={task.overdue ? 'font-medium text-destructive' : ''}>
            {formatDate(task.due_date)}
            {task.overdue && ' · vencida'}
        </span>
    );
}
