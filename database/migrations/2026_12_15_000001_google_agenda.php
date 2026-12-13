<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Étape 4 (0.4.0) : Google Agenda. Rendez-vous de l'agenda gardés en local pour la vue Semaine (fenêtre glissante),
 * et créneau d'une tâche (case « Créneau dans Google Agenda », identifiant de l'événement, durée).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->boolean('calendar_wanted')->default(false)->after('planned_time');
            $table->unsignedSmallInteger('calendar_minutes')->nullable()->after('calendar_wanted');
            $table->string('calendar_event_id', 255)->nullable()->after('calendar_minutes');
            $table->index('calendar_event_id');
        });

        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            $table->string('google_id', 255)->unique();
            $table->string('summary', 500)->nullable();
            $table->string('location', 500)->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('all_day')->default(false);
            $table->string('html_link', 1000)->nullable();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index('starts_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_events');
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['calendar_event_id']);
            $table->dropColumn(['calendar_wanted', 'calendar_minutes', 'calendar_event_id']);
        });
    }
};
