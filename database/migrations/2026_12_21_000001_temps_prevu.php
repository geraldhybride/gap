<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 0.8.7 : temps prévu d'une tâche, en minutes (`planned_minutes`). Il remplace « H prévue » (`planned_time`, une heure
 * de la journée reprise de Notion), vide sur toutes les tâches au 19/12/2026. Relançable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tasks', 'planned_minutes')) {
            Schema::table('tasks', function (Blueprint $table) {
                $table->unsignedInteger('planned_minutes')->nullable()->after('due_time');
            });
        }
        if (Schema::hasColumn('tasks', 'planned_time')) {
            Schema::table('tasks', function (Blueprint $table) {
                $table->dropColumn('planned_time');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('tasks', 'planned_time')) {
            Schema::table('tasks', function (Blueprint $table) {
                $table->time('planned_time')->nullable();
            });
        }
        if (Schema::hasColumn('tasks', 'planned_minutes')) {
            Schema::table('tasks', function (Blueprint $table) {
                $table->dropColumn('planned_minutes');
            });
        }
    }
};
