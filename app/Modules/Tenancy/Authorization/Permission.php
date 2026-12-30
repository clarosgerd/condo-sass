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
    /** RE4: aprobar la rendición de cuentas del mes (el directorio). */
    case BillingApprove = 'billing.approve';
    /** SD1 (ACC-21): ver los proveedores que recomienda la administración (residentes). */
    case SuppliersDirectory = 'suppliers.directory';
    // I2: comunicados (publicar, editar y ver las lecturas). Leerlos depende de la audiencia.
    case CommunityManage = 'community.manage';
    // VT1 (COM-03): crear, abrir y cerrar votaciones (administración y directorio) y votar (residentes).
    case PollsManage = 'polls.manage';
    case PollsVote = 'polls.vote';
    // K1: portería. Registrar ingresos y salidas (guardia), ver la bitácora y configurar los puntos
    // de acceso y las personas restringidas.
    case AccessRegister = 'access.register';
    case AccessView = 'access.view';
    case AccessManage = 'access.manage';
    // AL1 (ACC-18): activar la alarma (residentes) y atenderla (portería y administración).
    case AlarmsRaise = 'alarms.raise';
    case AlarmsRespond = 'alarms.respond';
    // LF1 (ACC-19): publicar en perdidos y encontrados, y ver el tablón; administrarlo (ver quién
    // publicó, resolver o sacar cualquiera).
    case LostFoundPost = 'lost_found.post';
    case LostFoundManage = 'lost_found.manage';
    // PV1 (ACC-20): mascotas y vehículos por vivienda. Cargar los de la vivienda propia (residentes),
    // ver todos y buscar una placa (portería), y cargar o corregir los de cualquiera (administración).
    case HouseholdRegister = 'household.register';
    case HouseholdView = 'household.view';
    case HouseholdManage = 'household.manage';
    // R1: tareas. Ver todas, administrarlas, y trabajar en las que uno tiene asignadas.
    case TasksView = 'tasks.view';
    case TasksManage = 'tasks.manage';
    case TasksWork = 'tasks.work';
    // T1: enviar solicitudes a la administración y ver en qué quedaron.
    case TasksRequest = 'tasks.request';

    // RS1 (Reservas): administrar áreas y reservas, mirarlas, y pedir para la vivienda propia.
    case ReservationsView = 'reservations.view';
    case ReservationsManage = 'reservations.manage';
    case ReservationsRequest = 'reservations.request';

    /** PE1 (Personal): ver el personal de la administradora asignado al condominio. */
    case StaffView = 'staff.view';

    /** PE2: cargar las ausencias y los reemplazos del personal del condominio. */
    case StaffManage = 'staff.manage';

    /** PE4: la cobertura y la asistencia resumida, sin datos personales (el directorio). */
    case StaffSummary = 'staff.summary';
}
