<?php

declare(strict_types=1);

use App\Modules\Billing\Support\SystemAccounts;
use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * E1: suma los permisos de cobranza a los roles y crea las cuentas de sistema (EXPEN) en los
 * condominios que ya existían. Los nuevos las reciben al crearse (CondominiumCreated). Va por SQL
 * directo, sin el modelo, para que la migración no dependa de cómo cambie el modelo después.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(SyncRolesAndPermissions::class)->handle();

        $now = now();

        foreach (DB::table('condominiums')->pluck('id') as $condominiumId) {
            foreach (SystemAccounts::ACCOUNTS as $code => $name) {
                DB::table('accounts')->upsert(
                    [[
                        'condominium_id' => $condominiumId, 'code' => $code, 'name' => $name, 'type' => 'income',
                        'is_system' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                    ]],
                    ['condominium_id', 'code'],
                    ['is_system', 'is_active', 'updated_at'],
                );
            }
        }
    }

    public function down(): void
    {
        // Las cuentas se van con la tabla (migración anterior); los permisos los limpia la próxima
        // sincronización si salen del enum.
    }
};
