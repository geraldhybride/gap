<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Projets (0.13.0) : un projet d'un client regroupe des tâches et des notes (un seul projet par tâche ou par note).
 * Supprimer un projet détache ses tâches et ses notes, sans les effacer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('hm_order_id')->nullable()->index(); // bon de commande, facultatif
            $table->string('name');
            $table->string('status', 20)->default('active')->index();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable(); // fin prévue : repère interne, jamais une date promise
            $table->text('description')->nullable();
            $table->timestamps();
        });

        foreach (['tasks', 'client_notes'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('project_id')->nullable()->after('client_id')->constrained()->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['tasks', 'client_notes'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('project_id');
            });
        }
        Schema::dropIfExists('projects');
    }
};
