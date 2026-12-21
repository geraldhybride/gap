<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bons de commande (0.11.0) : copie des bons de commande actifs des clients de HM (projets Frontiva aux statuts 2, 3
 * et 4, lus par l'API de HM), et lien facultatif d'une tâche vers l'un d'eux.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hm_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary(); // id du projet dans Frontiva
            $table->unsignedBigInteger('hm_client_id')->index();
            $table->string('number', 50)->nullable();
            $table->string('title')->nullable();
            $table->string('status', 100)->nullable();
            $table->string('category', 100)->nullable();
            $table->date('start_on')->nullable();
            $table->date('deadline_on')->nullable();
            $table->string('project_manager')->nullable();
            $table->timestamp('missing_since')->nullable(); // plus actif dans HM (clos, ou revenu en devis)
            $table->timestamps();
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->unsignedBigInteger('hm_order_id')->nullable()->index()->after('client_id');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['hm_order_id']);
            $table->dropColumn('hm_order_id');
        });
        Schema::dropIfExists('hm_orders');
    }
};
