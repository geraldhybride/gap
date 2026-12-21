<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Engagements (0.12.0) : date promise au client, distincte du jour prévu (due_on) ; historique de ses changements,
 * chacun avec son motif. Les tâches ouvertes qui avaient déjà une échéance sont « à qualifier » : Gérald décide une par
 * une s'il s'agit d'un engagement (décision du 21/12/2026), leur échéance reste un jour prévu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->date('promised_on')->nullable()->index()->after('due_time');
            $table->boolean('to_qualify')->default(false)->after('promised_on');
        });

        Schema::create('commitment_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->date('old_promised_on')->nullable();
            $table->date('new_promised_on')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        DB::table('tasks')->whereNotNull('due_on')
            ->whereIn('state', ['urgent', 'not_started', 'waiting', 'in_progress'])
            ->update(['to_qualify' => true]);
    }

    public function down(): void
    {
        Schema::dropIfExists('commitment_changes');
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['promised_on']);
            $table->dropColumn(['promised_on', 'to_qualify']);
        });
    }
};
