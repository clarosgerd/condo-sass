<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;

/**
 * C9: suma el permiso audit.view (administración y directorio). La Action es idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        // No se quita: si el permiso sale del enum, la próxima sincronización lo borra.
    }
};
