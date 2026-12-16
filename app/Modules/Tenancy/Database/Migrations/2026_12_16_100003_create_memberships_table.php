<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('condominium_id')->constrained('condominiums')->cascadeOnDelete();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();

            $table->unique(['user_id', 'condominium_id']);
            $table->index('condominium_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
    }
};
