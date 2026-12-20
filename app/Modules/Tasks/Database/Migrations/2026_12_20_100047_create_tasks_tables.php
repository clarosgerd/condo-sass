<?php

declare(strict_types=1);

use App\Modules\Tasks\Support\DefaultCatalogs;
use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * R1 y R2 (TAR-02, TAR-03): categorías, ubicaciones y tareas de cada condominio.
 *
 * - Los catálogos no se borran: se desactivan. El nombre es único sin distinguir mayúsculas.
 * - El número de la tarea es correlativo por condominio (Sequences, clave "tasks").
 * - Una tarea finalizada tiene su fecha de cierre; las demás, no.
 *
 * Los condominios que ya existen reciben los catálogos de arranque acá; los nuevos, al crearse. Suma
 * los permisos tasks.* con SyncRolesAndPermissions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->string('name', 60);
            $table->string('kind', 20);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
        });
        DB::statement("ALTER TABLE task_categories ADD CONSTRAINT task_categories_kind_check CHECK (kind IN ('repair', 'coexistence'))");

        Schema::create('locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->string('name', 60);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
        });

        foreach (['task_categories', 'locations'] as $catalog) {
            DB::statement("CREATE UNIQUE INDEX {$catalog}_condominium_name_unique ON {$catalog} (condominium_id, lower(name))");
            DB::statement("ALTER TABLE {$catalog} ADD CONSTRAINT {$catalog}_name_check CHECK (btrim(name) <> '')");
        }

        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('number');
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('new');
            $table->string('priority', 10)->default('medium');
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('location_id')->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->unique(['condominium_id', 'number']);
            $table->unique(['condominium_id', 'id']);
            $table->foreign(['condominium_id', 'category_id'])->references(['condominium_id', 'id'])->on('task_categories')->restrictOnDelete();
            $table->foreign(['condominium_id', 'location_id'])->references(['condominium_id', 'id'])->on('locations')->restrictOnDelete();
            $table->index(['condominium_id', 'status', 'due_date']);
            $table->index(['condominium_id', 'assignee_id']);
        });
        DB::statement("ALTER TABLE tasks ADD CONSTRAINT tasks_status_check CHECK (status IN ('new', 'in_progress', 'in_review', 'done') AND (status = 'done') = (completed_at IS NOT NULL))");
        DB::statement("ALTER TABLE tasks ADD CONSTRAINT tasks_priority_check CHECK (priority IN ('low', 'medium', 'high'))");

        $now = now();

        foreach (DB::table('condominiums')->pluck('id') as $condominiumId) {
            $row = ['condominium_id' => $condominiumId, 'created_at' => $now, 'updated_at' => $now];

            foreach (DefaultCatalogs::categories() as $name => $kind) {
                DB::table('task_categories')->insert([...$row, 'name' => $name, 'kind' => $kind]);
            }

            foreach (DefaultCatalogs::locations() as $name) {
                DB::table('locations')->insert([...$row, 'name' => $name]);
            }
        }

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('task_categories');
        DB::table('sequences')->where('key', 'tasks')->delete();
    }
};
