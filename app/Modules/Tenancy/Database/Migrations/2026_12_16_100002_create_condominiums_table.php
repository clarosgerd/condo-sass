<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('condominiums', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('name');
            $table->char('country', 2)->default('BO');
            $table->char('currency', 3)->default('BOB');
            $table->string('timezone', 64)->default('America/La_Paz');
            $table->string('unit_label', 30)->default('vivienda');
            $table->string('address')->nullable();
            $table->jsonb('settings')->nullable();
            $table->timestampsTz();

            $table->index('organization_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('condominiums');
    }
};
