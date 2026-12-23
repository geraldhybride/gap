<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Objectifs (0.16.0) : un cap de Gérald, sans client, qui regroupe des projets et des tâches de n'importe quels clients
 * (un seul objectif par projet ou par tâche). Supprimer un objectif les détache, sans les effacer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('objectives', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('outcome', 500)->nullable(); // résultat attendu
            $table->string('status', 20)->default('active')->index();
            $table->date('target_on')->nullable(); // date visée : repère, jamais une date promise
            $table->text('description')->nullable();
            $table->timestamps();
        });

        foreach (['tasks', 'projects'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('objective_id')->nullable()->after('client_id')->constrained()->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['tasks', 'projects'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('objective_id');
            });
        }
        Schema::dropIfExists('objectives');
    }
};
