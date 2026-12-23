<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Enums\MonthlyReportStatus;
use App\Modules\Billing\Models\MonthlyReport;
use App\Modules\Tenancy\Authorization\Permission;
use App\Modules\Tenancy\Policies\TenantPolicy;

/**
 * RE4: la rendición la ven quienes ven la cobranza; la arma y la cierra quien la gestiona; la aprueba
 * o la observa el directorio (billing.approve, que la administración no tiene).
 */
final class MonthlyReportPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::BillingView);
    }

    public function view(User $user, MonthlyReport $report): bool
    {
        return $this->allows($user, Permission::BillingView, $report);
    }

    /** Armar y cerrar (sin rendición todavía: por mes). */
    public function create(User $user): bool
    {
        return $this->allows($user, Permission::BillingManage);
    }

    public function review(User $user, MonthlyReport $report): bool
    {
        return $report->status === MonthlyReportStatus::Closed && $this->allows($user, Permission::BillingApprove, $report);
    }
}
