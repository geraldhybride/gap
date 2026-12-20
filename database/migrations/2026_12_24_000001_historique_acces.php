<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Historique des accès (0.10.0) : connexions, refus (compte, pays), lien de secours. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->string('ip', 45)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('email')->nullable();
            $table->string('path')->nullable();
            $table->string('user_agent')->nullable();
            // Refus d'un pays : une ligne par adresse et par heure, « hits » compte les tentatives.
            $table->unsignedInteger('hits')->default(1);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->index(['type', 'created_at']);
            $table->index(['ip', 'type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_events');
    }
};
