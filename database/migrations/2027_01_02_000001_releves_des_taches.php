<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Relevé quotidien du stock de tâches (0.17.0), pour les courbes de Statistiques › Tâches. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_snapshots', function (Blueprint $table) {
            $table->id();
            $table->date('day')->unique();
            foreach (['open', 'late', 'inbox', 'to_plan', 'promised'] as $figure) {
                $table->unsignedInteger($figure)->default(0);
            }
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_snapshots');
    }
};
