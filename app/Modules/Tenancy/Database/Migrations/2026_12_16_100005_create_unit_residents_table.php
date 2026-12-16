<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_residents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('condominium_id')->constrained('condominiums')->cascadeOnDelete();
            $table->unsignedBigInteger('unit_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('relation', 20)->default('owner');
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_billing_contact')->default(false);
            $table->date('since')->nullable();
            $table->date('until')->nullable();
            $table->timestampsTz();

            // La vivienda tiene que ser del mismo condominio que el residente.
            $table->foreign(['condominium_id', 'unit_id'])->references(['condominium_id', 'id'])->on('units')->cascadeOnDelete();
            $table->index(['condominium_id', 'unit_id']);
            $table->index(['condominium_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_residents');
    }
};
