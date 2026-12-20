<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Demandes de fonctionnalités pour GAP (0.8.11) : idées de Gérald ou de Claude, par rubrique, avec statut, priorité,
 * version prévue puis livrée (« demande n° X » dans CHANGELOG.md), motif de refus et date de chaque étape.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feature_requests', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('section', 30)->default('general');
            $table->string('status', 20)->default('requested');
            $table->unsignedTinyInteger('priority')->nullable();
            // Auteur : « Gérald » (saisie dans GAP) ou nom de l'agent (connecteur Claude) ; source app | claude.
            $table->string('author', 190)->nullable();
            $table->string('source', 10)->default('app');
            $table->string('target_version', 20)->nullable();
            $table->string('delivered_version', 20)->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_requests');
    }
};
