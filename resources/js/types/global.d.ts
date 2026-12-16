import type { Auth, CondominiumChoice, Tenant } from '@/types/auth';
import type { FlashToast } from '@/types/ui';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        flashDataType: {
            toast?: FlashToast;
            /** C7: enlace de una invitación recién creada o reenviada; se muestra una sola vez. */
            invitationLink?: string;
        };
        sharedPageProps: {
            name: string;
            auth: Auth;
            tenant: Tenant;
            condominiums: CondominiumChoice[];
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
