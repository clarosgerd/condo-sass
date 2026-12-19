import type { InvitationDetailProps } from '@/components/access/invitation-detail';
import { InvitationDetail } from '@/components/access/invitation-detail';
import { destroy, index } from '@/routes/condominium/access/invitations';

/**
 * N1 y N2 (ACC-09): la invitación del residente.
 */
export default function MyVisit(props: InvitationDetailProps) {
    return (
        <InvitationDetail
            {...props}
            revokeUrl={destroy(props.invitation.id).url}
        />
    );
}

MyVisit.layout = {
    breadcrumbs: [
        { title: 'Mis visitas', href: index() },
        { title: 'Invitación', href: index() },
    ],
};
