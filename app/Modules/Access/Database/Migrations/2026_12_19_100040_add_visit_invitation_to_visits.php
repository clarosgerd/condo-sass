<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O1 (ACC-10): con qué invitación entró la visita (source = invitation). Las dos del mismo
 * condominio (clave compuesta).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table): void {
            $table->unsignedBigInteger('visit_invitation_id')->nullable()->after('source');
            $table->foreign(['condominium_id', 'visit_invitation_id'])->references(['condominium_id', 'id'])->on('visit_invitations')->restrictOnDelete();
            $table->index(['condominium_id', 'visit_invitation_id']);
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table): void {
            $table->dropForeign(['condominium_id', 'visit_invitation_id']);
            $table->dropIndex(['condominium_id', 'visit_invitation_id']);
            $table->dropColumn('visit_invitation_id');
        });
    }
};
