<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;

/**
 * Carga el catálogo de roles y permisos (B5). Cuando el catálogo cambie, otra migración vuelve a
 * llamar a la misma Action: es idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        // Las tablas las borra la migración de spatie.
    }
};
