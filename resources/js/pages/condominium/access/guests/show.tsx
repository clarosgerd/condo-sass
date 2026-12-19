import type { InvitationDetailProps } from '@/components/access/invitation-detail';
import { InvitationDetail } from '@/components/access/invitation-detail';
import { destroy, index } from '@/routes/condominium/access/guests';

/**
 * O3 (ACC-09): una invitación de la administración.
 */
export default function GuestInvitation(props: InvitationDetailProps) {
    return (
        <InvitationDetail
            {...props}
            revokeUrl={destroy(props.invitation.id).url}
        />
    );
}

GuestInvitation.layout = {
    breadcrumbs: [
        { title: 'Invitaciones', href: index() },
        { title: 'Invitación', href: index() },
    ],
};
