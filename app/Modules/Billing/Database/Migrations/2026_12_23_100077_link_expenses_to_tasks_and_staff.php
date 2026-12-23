<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * RE5 (EGR-06 y PER-10): a qué se aplicó un egreso.
 *
 * - expenses.task_id: la tarea de mantenimiento que pagó (repuestos, el técnico). De la misma
 *   tarea del condominio; si se borra la tarea, el egreso queda sin el vínculo.
 * - expenses.staff_member_id y expense_templates.staff_member_id: el sueldo de una persona del
 *   personal (D-01: monto fijo mensual, por el gasto fijo). La persona es de la administradora; si
 *   se borra, el egreso queda sin el vínculo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->unsignedBigInteger('task_id')->nullable()->after('period');
            $table->foreignId('staff_member_id')->nullable()->after('task_id')->constrained('staff_members')->nullOnDelete();
            $table->index(['condominium_id', 'task_id']);
        });

        DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_task_foreign FOREIGN KEY (condominium_id, task_id) REFERENCES tasks (condominium_id, id) ON DELETE SET NULL (task_id)');

        Schema::table('expense_templates', function (Blueprint $table) {
            $table->foreignId('staff_member_id')->nullable()->after('supplier_id')->constrained('staff_members')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expense_templates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('staff_member_id');
        });

        DB::statement('ALTER TABLE expenses DROP CONSTRAINT expenses_task_foreign');

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropIndex(['condominium_id', 'task_id']);
            $table->dropConstrainedForeignId('staff_member_id');
            $table->dropColumn('task_id');
        });
    }
};
