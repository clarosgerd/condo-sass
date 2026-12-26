<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * SD1 (ACC-21): el directorio de proveedores (EG1) se abre a los residentes. La administración marca
 * cuáles recomienda, con un rubro y una nota para los residentes (aparte de las notas internas). Un
 * recomendado tiene teléfono y rubro: el residente lo llama directamente.
 *
 * Suma el permiso suppliers.directory (propietario e inquilino).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('category', 20)->nullable();
            $table->boolean('recommended')->default(false);
            $table->string('public_note', 300)->nullable();
        });

        DB::statement("ALTER TABLE suppliers ADD CONSTRAINT suppliers_category_check CHECK (category IS NULL OR category IN ('plumbing', 'electrical', 'gas', 'locksmith', 'cleaning', 'gardening', 'painting', 'masonry', 'pest_control', 'appliances', 'internet', 'moving', 'other'))");
        DB::statement('ALTER TABLE suppliers ADD CONSTRAINT suppliers_recommended_check CHECK (NOT recommended OR (phone IS NOT NULL AND category IS NOT NULL))');

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE suppliers DROP CONSTRAINT IF EXISTS suppliers_recommended_check');
        DB::statement('ALTER TABLE suppliers DROP CONSTRAINT IF EXISTS suppliers_category_check');

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn(['category', 'recommended', 'public_note']);
        });
    }
};
