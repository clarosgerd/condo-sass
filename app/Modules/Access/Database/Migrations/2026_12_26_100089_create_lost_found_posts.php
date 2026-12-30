<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * LF1 (ACC-19): el tablón de perdidos y encontrados. Publican residentes, portería y la
 * administración; lo ven todos. El contacto es por portería: quien publicó se muestra solo a
 * portería y a la administración, y la vivienda solo si quien publica quiere (`show_unit`).
 *
 * - open: publicado.
 * - resolved: apareció o lo retiraron (`resolution`, opcional).
 * - removed: lo sacó quien lo publicó o la administración; no se muestra y la foto se borra.
 *
 * Suma los permisos lost_found.post (residentes y portería) y lost_found.manage (portería y
 * administración: ven quién publicó y resuelven o sacan cualquiera).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lost_found_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 10);
            $table->string('subject', 10);
            $table->string('title', 80);
            $table->string('description', 500)->nullable();
            $table->string('place', 120)->nullable();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->boolean('show_unit')->default(false);
            $table->string('photo_path')->nullable();
            $table->string('status', 10)->default('open');
            $table->timestampTz('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution', 200)->nullable();
            $table->timestampTz('removed_at')->nullable();
            $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['condominium_id', 'status', 'created_at']);
        });

        DB::statement('ALTER TABLE lost_found_posts ADD CONSTRAINT lost_found_posts_unit_foreign FOREIGN KEY (condominium_id, unit_id) REFERENCES units (condominium_id, id) ON DELETE SET NULL (unit_id)');
        DB::statement("ALTER TABLE lost_found_posts ADD CONSTRAINT lost_found_posts_kind_check CHECK (kind IN ('lost', 'found'))");
        DB::statement("ALTER TABLE lost_found_posts ADD CONSTRAINT lost_found_posts_subject_check CHECK (subject IN ('pet', 'child', 'object'))");
        DB::statement("ALTER TABLE lost_found_posts ADD CONSTRAINT lost_found_posts_status_check CHECK (status IN ('open', 'resolved', 'removed'))");
        DB::statement("ALTER TABLE lost_found_posts ADD CONSTRAINT lost_found_posts_resolved_check CHECK (status <> 'resolved' OR resolved_at IS NOT NULL)");
        DB::statement("ALTER TABLE lost_found_posts ADD CONSTRAINT lost_found_posts_removed_check CHECK (status <> 'removed' OR removed_at IS NOT NULL)");

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        Schema::dropIfExists('lost_found_posts');
    }
};
