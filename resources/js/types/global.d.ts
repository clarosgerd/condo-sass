import type { Auth, CondominiumChoice, Tenant } from '@/types/auth';
import type {
    AccountImportResult,
    ConsumptionImportResult,
} from '@/types/billing';
import type { ExpenseImportResult } from '@/types/expenses';
import type { NavSection } from '@/types/navigation';
import type { UtilityReadingsResult } from '@/types/utilities';
import type { ImportResult } from '@/types/tenancy';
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
            /** C5: resultado de la importación de viviendas. */
            importResult?: ImportResult;
            /** E2: resultado de la carga de cuentas. */
            accountImportResult?: AccountImportResult;
            /** F4: resultado de la carga de consumos. */
            consumptionImportResult?: ConsumptionImportResult;
            /** SP5: resultado de las lecturas del mes cargadas a mano. */
            utilityReadingsResult?: UtilityReadingsResult;
            /** EG2: resultado de la carga de egresos. */
            expenseImportResult?: ExpenseImportResult;
        };
        sharedPageProps: {
            name: string;
            auth: Auth;
            tenant: Tenant;
            condominiums: CondominiumChoice[];
            navigation: NavSection[];
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
