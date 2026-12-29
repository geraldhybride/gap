<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Détail de chaque tentative d'accès (0.19.0), gardé 12 mois : une ligne par tentative, même refusée. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('access_event_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('ip', 45)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('region', 120)->nullable();
            $table->string('city', 120)->nullable();
            $table->unsignedInteger('asn')->nullable();
            $table->string('operator')->nullable();
            // Nom de machine (DNS inverse), cherché après coup : null = à chercher, vide = aucun.
            $table->string('hostname')->nullable();
            $table->string('email')->nullable();
            $table->string('method', 10)->nullable();
            $table->string('host')->nullable();
            $table->string('path', 500)->nullable();
            $table->text('query')->nullable();
            $table->string('referer', 500)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('language', 120)->nullable();
            $table->json('technical')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['ip', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_details');
    }
};
