<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ordre des cartes choisi dans la vue Semaine (0.10.3) : rang dans son jour ou dans « À planifier » ; vide = ordre par heure. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->unsignedInteger('week_order')->nullable()->after('board_order_state');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn('week_order');
        });
    }
};
