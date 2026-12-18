<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Authorization;

/**
 * Catálogo de permisos dentro de un condominio. Los nombres llevan punto para no chocar con las
 * habilidades de las Policies (viewAny, update…): spatie los resuelve en Gate::before.
 *
 * Cada módulo nuevo suma aquí sus permisos y los asigna en CondominiumRole::permissions(); una
 * migración que llama a SyncRolesAndPermissions los lleva a la base.
 */
enum Permission: string
{
    case CondominiumUpdate = 'condominium.update';
    case UnitsView = 'units.view';
    case UnitsManage = 'units.manage';
    case ResidentsView = 'residents.view';
    case ResidentsManage = 'residents.manage';
    case MembersManage = 'members.manage';
    case AuditView = 'audit.view';
    // E1: cobranza (cuentas, tarifas, cargos y abonos).
    case BillingView = 'billing.view';
    case BillingManage = 'billing.manage';
    // I2: comunicados (publicar, editar y ver las lecturas). Leerlos depende de la audiencia.
    case CommunityManage = 'community.manage';
}
