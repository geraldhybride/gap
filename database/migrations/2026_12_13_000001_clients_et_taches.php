<?php

use App\Enums\TaskOptionField;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Étape 2 (0.2.0) : clients de Hybride Manager (copie relue chaque nuit), clients de GAP (reliés ou non à HM ;
 * internes HC et Nematis), listes de valeurs modifiables et tâches.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Copie des clients de HM (API en lecture), jamais modifiée à la main.
        Schema::create('hm_clients', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary(); // numéro du client dans HM
            $table->string('name');
            $table->unsignedBigInteger('frontiva_id')->nullable();
            $table->string('url', 500)->nullable();
            $table->json('sites')->nullable();
            $table->timestamp('missing_since')->nullable(); // absent de la dernière lecture
            $table->timestamps();
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_internal')->default(false);
            $table->unsignedBigInteger('hm_client_id')->nullable()->unique();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('name');
        });

        Schema::create('task_options', function (Blueprint $table) {
            $table->id();
            $table->string('field', 20);
            $table->string('label');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['field', 'label']);
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->string('name', 500);
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->string('state', 20)->default('not_started');
            $table->string('track', 20)->default('inbox');
            $table->date('due_on')->nullable();
            $table->time('due_time')->nullable();
            $table->time('planned_time')->nullable(); // « H prévue »
            $table->foreignId('when_id')->nullable()->constrained('task_options')->nullOnDelete();
            $table->foreignId('type_id')->nullable()->constrained('task_options')->nullOnDelete();
            $table->foreignId('action_id')->nullable()->constrained('task_options')->nullOnDelete();
            $table->foreignId('channel_id')->nullable()->constrained('task_options')->nullOnDelete();
            $table->text('summary')->nullable();
            $table->timestamp('closed_at')->nullable(); // passage à « Terminé »
            // Reprise de Notion (import unique) : page d'origine et lead time saisi dans Notion.
            $table->string('notion_id', 64)->nullable()->unique();
            $table->string('notion_url', 500)->nullable();
            $table->string('notion_lead_time', 50)->nullable();
            $table->timestamps();
            $table->index(['state', 'track']);
            $table->index('due_on');
            $table->index('closed_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('preferences')->nullable();
        });

        $now = now();
        foreach (TaskOptionField::cases() as $field) {
            foreach ($field->defaults() as $i => $label) {
                DB::table('task_options')->insert(['field' => $field->value, 'label' => $label, 'sort' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        DB::table('clients')->insert([
            ['name' => 'HC', 'is_internal' => true, 'notes' => 'Hybride Conseil (interne)', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Nematis', 'is_internal' => true, 'notes' => 'Nematis (interne)', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('preferences'));
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('task_options');
        Schema::dropIfExists('clients');
        Schema::dropIfExists('hm_clients');
    }
};
