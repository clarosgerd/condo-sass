<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Push web: un navegador se registra con la sesión web, que no tiene token de Sanctum. Los
 * dispositivos de la app lo siguen teniendo siempre.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE device_tokens ALTER COLUMN personal_access_token_id DROP NOT NULL');
        DB::statement("ALTER TABLE device_tokens ADD CONSTRAINT device_tokens_session_check CHECK (personal_access_token_id IS NOT NULL OR platform = 'web')");
    }

    public function down(): void
    {
        DB::statement('DELETE FROM device_tokens WHERE personal_access_token_id IS NULL');
        DB::statement('ALTER TABLE device_tokens DROP CONSTRAINT device_tokens_session_check');
        DB::statement('ALTER TABLE device_tokens ALTER COLUMN personal_access_token_id SET NOT NULL');
    }
};
