<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TV1 (TAR-13): quién más ve una tarea privada, además de la administración, el directorio y el
 * responsable.
 *
 * - `task_staff`: personal de mantenimiento que la ve entera, comenta y sube fotos (no cambia el
 *   estado).
 * - `task_units`: viviendas cuyos residentes la ven como una pública (título, categoría, ubicación
 *   y estado).
 *
 * Las listas también las tienen las recurrentes, para copiarlas a cada tarea que crean. Con la tarea
 * pública no cuentan: ya la ven todos.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['task' => 'tasks', 'recurring_task' => 'recurring_tasks'] as $owner => $table) {
            Schema::create("{$owner}_staff", function (Blueprint $blueprint) use ($owner, $table): void {
                $blueprint->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
                $blueprint->unsignedBigInteger("{$owner}_id");
                $blueprint->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $blueprint->primary(["{$owner}_id", 'user_id']);
                $blueprint->foreign(['condominium_id', "{$owner}_id"])->references(['condominium_id', 'id'])->on($table)->cascadeOnDelete();
            });

            Schema::create("{$owner}_units", function (Blueprint $blueprint) use ($owner, $table): void {
                $blueprint->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
                $blueprint->unsignedBigInteger("{$owner}_id");
                $blueprint->unsignedBigInteger('unit_id');
                $blueprint->primary(["{$owner}_id", 'unit_id']);
                $blueprint->foreign(['condominium_id', "{$owner}_id"])->references(['condominium_id', 'id'])->on($table)->cascadeOnDelete();
                $blueprint->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->cascadeOnDelete();
                $blueprint->index('unit_id');
            });
        }
    }

    public function down(): void
    {
        foreach (['recurring_task', 'task'] as $owner) {
            Schema::dropIfExists("{$owner}_units");
            Schema::dropIfExists("{$owner}_staff");
        }
    }
};
