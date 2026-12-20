<?php

declare(strict_types=1);

use App\Modules\Community\Support\DefaultMessageTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mensajes comunes para WhatsApp (16-whatsapp-backlog.md). Cada condominio tiene los suyos: arranca con
 * los de DefaultMessageTemplates (los que ya existen, acá; los nuevos, en CondominiumCreated) y los
 * cambia o borra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->string('topic', 40);
            $table->string('title', 80);
            $table->text('body');
            $table->timestampsTz();

            $table->index(['condominium_id', 'topic']);
        });

        DB::statement("ALTER TABLE message_templates ADD CONSTRAINT message_templates_text_check CHECK (btrim(topic) <> '' AND btrim(title) <> '' AND btrim(body) <> '')");

        $now = now();

        foreach (DB::table('condominiums')->pluck('id') as $condominiumId) {
            foreach (DefaultMessageTemplates::all() as $template) {
                DB::table('message_templates')->insert([...$template, 'condominium_id' => $condominiumId, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('message_templates');
    }
};
