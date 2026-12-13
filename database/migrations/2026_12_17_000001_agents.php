<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Étape 6 (0.6.0) : registre des agents (tâches planifiées de claude.ai lancées par leur déclencheur API),
 * leurs lancements, et le lien des comptes rendus vers l'agent et le lancement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->string('name', 180)->unique();
            $table->text('role')->nullable();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->string('trigger_id', 100);
            $table->text('token');
            $table->text('default_text')->nullable();
            $table->json('schedule_days')->nullable();
            $table->string('schedule_time', 5)->nullable();
            $table->boolean('enabled')->default(true);
            $table->timestamp('next_run_at')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
        });

        Schema::create('agent_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->string('trigger', 20);
            $table->string('status', 20);
            $table->text('text')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('session_id', 191)->nullable();
            $table->string('session_url', 300)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['agent_id', 'created_at']);
        });

        Schema::table('agent_reports', function (Blueprint $table) {
            $table->foreignId('agent_id')->nullable()->after('agent')->constrained()->nullOnDelete();
            $table->foreignId('agent_run_id')->nullable()->after('agent_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('agent_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('agent_run_id');
            $table->dropConstrainedForeignId('agent_id');
        });
        Schema::dropIfExists('agent_runs');
        Schema::dropIfExists('agents');
    }
};
