<?php

declare(strict_types=1);

use App\Modules\Community\Support\DefaultMessageTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WP1 (BIL-16): algunos mensajes los usa el sistema y se reconocen por su clave (key), no por el
 * título que la administración puede cambiar. El primero es el recordatorio de deuda a una persona
 * (debt_reminder). Uno por condominio; se edita, pero no se borra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('message_templates', function (Blueprint $table): void {
            $table->string('key', 40)->nullable()->after('condominium_id');
        });

        DB::statement('CREATE UNIQUE INDEX message_templates_key_unique ON message_templates (condominium_id, key) WHERE key IS NOT NULL');

        $now = now();
        $reminder = DefaultMessageTemplates::debtReminder();

        foreach (DB::table('condominiums')->pluck('id') as $condominiumId) {
            DB::table('message_templates')->insert([...$reminder, 'condominium_id' => $condominiumId, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        DB::table('message_templates')->whereNotNull('key')->delete();
        DB::statement('DROP INDEX IF EXISTS message_templates_key_unique');

        Schema::table('message_templates', function (Blueprint $table): void {
            $table->dropColumn('key');
        });
    }
};
