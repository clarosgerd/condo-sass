<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T1 y T2 (TAR-06, TAR-07, TAR-10): solicitudes de los residentes y tareas visibles para ellos.
 *
 * - Una solicitud está pendiente, unida a una tarea, o archivada con su motivo. Varias se pueden unir
 *   a la misma tarea; si esa tarea se borra, vuelven a quedar pendientes.
 * - Un adjunto es de una tarea o de una solicitud.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', fn (Blueprint $table) => $table->boolean('is_public')->default(false));

        Schema::create('task_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('location_id')->nullable();
            $table->unsignedBigInteger('task_id')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->string('archive_reason', 500)->nullable();
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
            $table->foreign(['condominium_id', 'category_id'])->references(['condominium_id', 'id'])->on('task_categories')->restrictOnDelete();
            $table->foreign(['condominium_id', 'location_id'])->references(['condominium_id', 'id'])->on('locations')->restrictOnDelete();
            $table->index(['condominium_id', 'user_id']);
            $table->index(['condominium_id', 'task_id']);
        });
        // Solo task_id queda en nulo: el condominio no cambia.
        DB::statement('ALTER TABLE task_requests ADD CONSTRAINT task_requests_task_foreign FOREIGN KEY (condominium_id, task_id) REFERENCES tasks (condominium_id, id) ON DELETE SET NULL (task_id)');
        DB::statement('ALTER TABLE task_requests ADD CONSTRAINT task_requests_state_check CHECK ((archived_at IS NULL) = (archive_reason IS NULL) AND (task_id IS NULL OR archived_at IS NULL))');

        Schema::table('task_attachments', function (Blueprint $table): void {
            $table->unsignedBigInteger('request_id')->nullable();
            $table->foreign(['condominium_id', 'request_id'])->references(['condominium_id', 'id'])->on('task_requests')->cascadeOnDelete();
            $table->index(['condominium_id', 'request_id']);
        });
        DB::statement('ALTER TABLE task_attachments ALTER COLUMN task_id DROP NOT NULL');
        DB::statement('ALTER TABLE task_attachments ADD CONSTRAINT task_attachments_owner_check CHECK (num_nonnulls(task_id, request_id) = 1)');

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE task_attachments DROP CONSTRAINT task_attachments_owner_check');
        DB::table('task_attachments')->whereNotNull('request_id')->delete();
        Schema::table('task_attachments', fn (Blueprint $table) => $table->dropColumn('request_id'));
        DB::statement('ALTER TABLE task_attachments ALTER COLUMN task_id SET NOT NULL');
        Schema::dropIfExists('task_requests');
        Schema::table('tasks', fn (Blueprint $table) => $table->dropColumn('is_public'));
    }
};
