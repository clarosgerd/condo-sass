import { Badge } from '@/components/ui/badge';
import type { OrganizationStatus } from '@/types';

export function OrganizationStatusBadge({
    status,
}: {
    status: OrganizationStatus;
}) {
    if (status === 'pending') {
        return <Badge variant="outline">En revisión</Badge>;
    }

    if (status === 'rejected') {
        return <Badge variant="destructive">Rechazada</Badge>;
    }

    return status === 'active' ? (
        <Badge variant="secondary">Activa</Badge>
    ) : (
        <Badge variant="destructive">Suspendida</Badge>
    );
}
