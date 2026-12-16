import { Badge } from '@/components/ui/badge';
import type { OrganizationStatus } from '@/types';

export function OrganizationStatusBadge({
    status,
}: {
    status: OrganizationStatus;
}) {
    return status === 'active' ? (
        <Badge variant="secondary">Activa</Badge>
    ) : (
        <Badge variant="destructive">Suspendida</Badge>
    );
}
