<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * I2 (COM-01): comunicados con audiencia y sus lecturas (03-modelo-de-datos).
 *
 * - audience: all (todos), block (los residentes de un bloque) o role (quienes tienen un rol); el
 *   bloque o el rol va en audience_value.
 * - Borrador mientras published_at es null. Al publicarse se manda el correo una sola vez.
 * - Una lectura por persona y comunicado.
 *
 * Suma el permiso community.manage (administración) con SyncRolesAndPermissions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->string('title', 150);
            $table->text('body');
            $table->string('audience', 10)->default('all');
            $table->string('audience_value', 50)->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['condominium_id', 'id']);
            $table->index(['condominium_id', 'published_at']);
        });

        DB::statement("ALTER TABLE announcements ADD CONSTRAINT announcements_audience_check CHECK (
            (audience = 'all' AND audience_value IS NULL)
            OR (audience IN ('block', 'role') AND audience_value IS NOT NULL AND audience_value <> '')
        )");

        Schema::create('announcement_reads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->unsignedBigInteger('announcement_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('read_at');

            $table->foreign(['condominium_id', 'announcement_id'])->references(['condominium_id', 'id'])->on('announcements')->cascadeOnDelete();
            $table->unique(['announcement_id', 'user_id']);
        });

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_reads');
        Schema::dropIfExists('announcements');
    }
};
