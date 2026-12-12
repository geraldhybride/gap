<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Étape 3 (0.3.0) : saisies de temps. Une saisie = un chrono (started_at, ended_at null tant qu'il tourne) ou une
 * saisie à la main ; minutes = durée retenue (touch time). Rattachée à une tâche, ou seulement à un client.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->unsignedInteger('minutes')->nullable();
            $table->boolean('billable')->default(true);
            $table->string('source', 20)->default('manual');
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index('started_at');
            $table->index(['client_id', 'started_at']);
            $table->index('ended_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entries');
    }
};
