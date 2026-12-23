import type { MonthlyReportStatus } from '@/types';

/** RE4: el color del estado de una rendición. */
export const MONTHLY_REPORT_VARIANT: Record<
    MonthlyReportStatus,
    'default' | 'secondary' | 'outline' | 'destructive'
> = {
    draft: 'outline',
    closed: 'secondary',
    observed: 'destructive',
    approved: 'default',
};
