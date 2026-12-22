<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O3 (ACC-09): la invitación la hizo la administración, no un residente. host_id sigue siendo la
 * persona que la cargó, que además puede vivir en el condominio: por eso hace falta la marca.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visit_invitations', function (Blueprint $table): void {
            $table->boolean('by_administration')->default(false)->after('host_id');
        });
    }

    public function down(): void
    {
        Schema::table('visit_invitations', function (Blueprint $table): void {
            $table->dropColumn('by_administration');
        });
    }
};
