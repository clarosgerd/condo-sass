<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * X6: el cambio de plan que pidió la administradora. Rige desde el 1.º del mes siguiente; hasta
 * entonces sigue con el suyo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->foreignId('next_plan_id')->nullable()->constrained('plans')->restrictOnDelete();
            $table->date('next_plan_from')->nullable();
        });
        DB::statement('ALTER TABLE organizations ADD CONSTRAINT organizations_next_plan_check CHECK ((next_plan_id IS NULL) = (next_plan_from IS NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE organizations DROP CONSTRAINT organizations_next_plan_check');
        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('next_plan_id');
            $table->dropColumn('next_plan_from');
        });
    }
};
