<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RC1 y RC2 (TAR-12): las reglas de las tareas recurrentes, con su número R por condominio, y cada
 * ocurrencia que ya creó su tarea.
 *
 * - Diaria: `weekdays` vacío = todos los días; [1..5] = de lunes a viernes. Sin «cada N».
 * - Semanal: uno o más días ISO (1 = lunes) cada `interval` semanas.
 * - Mensual: el día `month_day` cada `interval` meses; si el mes no lo tiene, el último.
 *
 * La próxima fecha no se guarda: se calcula desde la regla (Support/Recurrence). `active_since` es
 * el día en que se creó o se reactivó: antes de ese día no genera nada.
 *
 * `recurring_task_runs` hace que cada ocurrencia se cree una sola vez: el único es por regla y fecha.
 * Si la tarea se borra, la fila queda (sin tarea) y la ocurrencia no se vuelve a crear.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('number');
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('priority', 10)->default('medium');
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('location_id')->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->boolean('is_public')->default(false);
            $table->string('frequency', 10);
            $table->unsignedSmallInteger('interval')->default(1);
            $table->jsonb('weekdays')->nullable();
            $table->unsignedSmallInteger('month_day')->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedSmallInteger('lead_days')->default(0);
            $table->boolean('is_active')->default(true);
            $table->date('active_since');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['condominium_id', 'number']);
            $table->unique(['condominium_id', 'id']);
            $table->foreign(['condominium_id', 'category_id'])->references(['condominium_id', 'id'])->on('task_categories')->restrictOnDelete();
            $table->foreign(['condominium_id', 'location_id'])->references(['condominium_id', 'id'])->on('locations')->restrictOnDelete();
            $table->index(['condominium_id', 'is_active']);
        });

        DB::statement("ALTER TABLE recurring_tasks ADD CONSTRAINT recurring_tasks_priority_check CHECK (priority IN ('low', 'medium', 'high'))");
        DB::statement("ALTER TABLE recurring_tasks ADD CONSTRAINT recurring_tasks_frequency_check CHECK (frequency IN ('daily', 'weekly', 'monthly'))");
        DB::statement('ALTER TABLE recurring_tasks ADD CONSTRAINT recurring_tasks_interval_check CHECK (interval BETWEEN 1 AND 12 AND (frequency <> \'daily\' OR interval = 1))');
        DB::statement("ALTER TABLE recurring_tasks ADD CONSTRAINT recurring_tasks_weekly_check CHECK (frequency <> 'weekly' OR jsonb_array_length(weekdays) > 0)");
        DB::statement("ALTER TABLE recurring_tasks ADD CONSTRAINT recurring_tasks_monthly_check CHECK ((frequency = 'monthly') = (month_day IS NOT NULL) AND (month_day IS NULL OR month_day BETWEEN 1 AND 31))");
        DB::statement('ALTER TABLE recurring_tasks ADD CONSTRAINT recurring_tasks_lead_check CHECK (lead_days <= 30)');
        DB::statement('ALTER TABLE recurring_tasks ADD CONSTRAINT recurring_tasks_dates_check CHECK (ends_on IS NULL OR ends_on >= starts_on)');

        Schema::create('recurring_task_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('recurring_task_id');
            $table->date('occurs_on');
            $table->foreignId('task_id')->nullable()->unique()->constrained('tasks')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['recurring_task_id', 'occurs_on']);
            $table->foreign(['condominium_id', 'recurring_task_id'])->references(['condominium_id', 'id'])->on('recurring_tasks')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_task_runs');
        Schema::dropIfExists('recurring_tasks');
        DB::table('sequences')->where('key', 'recurring_tasks')->delete();
    }
};
