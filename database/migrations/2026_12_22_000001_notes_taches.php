<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 0.8.9 : une tâche liée à plusieurs notes, une note à plusieurs tâches (table `client_note_task`). Le lien unique
 * `client_notes.task_id` est repris dans la table puis retiré. Relançable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('client_note_task')) {
            Schema::create('client_note_task', function (Blueprint $table) {
                $table->foreignId('client_note_id')->constrained()->cascadeOnDelete();
                $table->foreignId('task_id')->constrained()->cascadeOnDelete();
                $table->primary(['client_note_id', 'task_id']);
                $table->index('task_id');
            });
        }

        if (Schema::hasColumn('client_notes', 'task_id')) {
            DB::statement('INSERT INTO client_note_task (client_note_id, task_id) SELECT id, task_id FROM client_notes WHERE task_id IS NOT NULL');
            Schema::table('client_notes', function (Blueprint $table) {
                $table->dropConstrainedForeignId('task_id');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('client_notes', 'task_id')) {
            Schema::table('client_notes', function (Blueprint $table) {
                $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            });
        }
        Schema::dropIfExists('client_note_task');
    }
};
