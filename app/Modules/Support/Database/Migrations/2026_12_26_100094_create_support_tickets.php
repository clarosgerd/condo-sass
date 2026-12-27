<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SP1 (PLT-08): los pedidos de soporte de una administradora a la plataforma, con su conversación y sus
 * capturas. Son de la administradora, no de un condominio: el condominio desde donde se abrió es solo un
 * dato (`source_condominium_id`, a propósito sin el nombre `condominium_id`, para que el superadmin los
 * vea todos sin condominio activo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_condominium_id')->nullable()->constrained('condominiums')->nullOnDelete();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 20);
            $table->string('priority', 20)->default('normal');
            $table->string('subject', 150);
            $table->string('status', 20)->default('open');
            // Dónde estaba y con qué navegador, para reproducir la falla.
            $table->string('page_url', 500)->nullable();
            $table->string('user_agent', 300)->nullable();
            $table->timestampTz('last_message_at');
            $table->boolean('last_from_platform')->default(false);
            $table->timestampTz('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['organization_id', 'last_message_at']);
            $table->index(['status', 'last_message_at']);
        });

        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_kind_check CHECK (kind IN ('question', 'bug', 'change'))");
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_priority_check CHECK (priority IN ('low', 'normal', 'high'))");
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_status_check CHECK (status IN ('open', 'in_progress', 'resolved'))");
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_resolved_check CHECK ((status = 'resolved') = (resolved_at IS NOT NULL))");

        Schema::create('support_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Lo escribió el soporte de la plataforma (superadmin) o la administradora.
            $table->boolean('from_platform')->default(false);
            $table->text('body');
            $table->timestampTz('created_at');

            $table->index(['ticket_id', 'id']);
        });

        DB::statement('ALTER TABLE support_messages ADD CONSTRAINT support_messages_body_check CHECK (char_length(body) BETWEEN 1 AND 5000)');

        Schema::create('support_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('support_messages')->cascadeOnDelete();
            $table->string('path', 300);
            $table->string('name', 200);
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_attachments');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
    }
};
