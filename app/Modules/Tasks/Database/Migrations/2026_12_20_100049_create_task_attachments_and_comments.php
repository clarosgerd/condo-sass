<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S1 y S2 (TAR-04, TAR-05): los adjuntos y los comentarios de cada tarea. Se borran con ella.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_attachments', function (Blueprint $table): void {
            $this->entry($table);
            $table->string('file_path');
            $table->string('file_name');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
        });

        Schema::create('task_comments', function (Blueprint $table): void {
            $this->entry($table);
            $table->text('body');
        });
        DB::statement("ALTER TABLE task_comments ADD CONSTRAINT task_comments_body_check CHECK (btrim(body) <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('task_comments');
        Schema::dropIfExists('task_attachments');
    }

    private function entry(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('condominium_id')->constrained('condominiums')->restrictOnDelete();
        $table->unsignedBigInteger('task_id');
        $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
        $table->timestampsTz();

        $table->foreign(['condominium_id', 'task_id'])->references(['condominium_id', 'id'])->on('tasks')->cascadeOnDelete();
        $table->index(['condominium_id', 'task_id']);
    }
};
