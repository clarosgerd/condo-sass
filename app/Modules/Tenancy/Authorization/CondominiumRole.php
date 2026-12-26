<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Authorization;

/**
 * Roles por condominio (01-producto-y-alcance.md §3). Son globales en la tabla `roles` y se asignan
 * por condominio: una persona puede ser administradora en uno y propietaria en otro.
 */
enum CondominiumRole: string
{
    case Admin = 'admin';
    case Board = 'board';
    case Accountant = 'accountant';
    case Maintenance = 'maintenance';
    case Guard = 'guard';
    case Owner = 'owner';
    case Tenant = 'tenant';

    public function label(): string
    {
        return match ($this) {
            self::Admin => __('Administrador'),
            self::Board => __('Directorio'),
            self::Accountant => __('Contador'),
            self::Maintenance => __('Mantenimiento'),
            self::Guard => __('Guardia'),
            self::Owner => __('Propietario'),
            self::Tenant => __('Inquilino'),
        };
    }

    /** Roles de residente: se invitan con una vivienda y la vivienda da el rol (C4, C7). */
    public function isResident(): bool
    {
        return $this === self::Owner || $this === self::Tenant;
    }

    /**
     * Matriz de 01-producto-y-alcance.md §3, limitada a los recursos que ya existen. Los módulos
     * siguientes (cobranza, portería, reservas…) suman sus permisos aquí.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            // Todo menos aprobar la rendición: la cierra la administración y la aprueba el directorio (RE4).
            // Tampoco activa la alarma: la atiende (AL1).
            self::Admin => array_values(array_filter(Permission::cases(), fn (Permission $permission) => ! in_array($permission, [Permission::BillingApprove, Permission::AlarmsRaise], true))),
            self::Board => [Permission::UnitsView, Permission::ResidentsView, Permission::AuditView, Permission::BillingView, Permission::BillingApprove, Permission::AccessView, Permission::TasksView, Permission::ReservationsView, Permission::StaffSummary, Permission::PollsManage],
            self::Accountant => [Permission::UnitsView, Permission::ResidentsView, Permission::BillingView, Permission::BillingManage],
            self::Guard => [Permission::AccessRegister, Permission::AlarmsRespond, Permission::LostFoundPost, Permission::LostFoundManage, Permission::HouseholdView, Permission::TasksRequest],
            self::Maintenance => [Permission::TasksWork],
            self::Owner, self::Tenant => [Permission::TasksRequest, Permission::ReservationsRequest, Permission::AlarmsRaise, Permission::LostFoundPost, Permission::HouseholdRegister, Permission::SuppliersDirectory, Permission::PollsVote],
        };
    }
}
