<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ordre des cartes choisi dans le Kanban (0.10.2) : un rang par vue, Par suivi et Par état ; vide = ordre par échéance. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->unsignedInteger('board_order_track')->nullable()->after('track');
            $table->unsignedInteger('board_order_state')->nullable()->after('board_order_track');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn(['board_order_track', 'board_order_state']);
        });
    }
};
