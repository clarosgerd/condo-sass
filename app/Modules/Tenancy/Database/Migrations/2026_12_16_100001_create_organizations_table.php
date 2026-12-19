<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->char('country', 2)->default('BO');
            $table->string('plan')->nullable();
            $table->string('status', 20)->default('active');
            $table->string('contact_email')->nullable();
            // Con zona horaria (timestamptz), según la convención de 03-modelo-de-datos.md.
            $table->timestampsTz();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
