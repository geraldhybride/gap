<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 0.8.0 : plusieurs chronos à la fois, avec pause, et extension Chrome. Une saisie en pause garde `paused_at` (début
 * de la pause en cours) ; `paused_seconds` cumule les pauses terminées, retirées de la durée. Client OAuth fixe de
 * l'extension (public, PKCE), identifiant dans config('gap.extension.client_id').
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('time_entries', function (Blueprint $table) {
            $table->timestamp('paused_at')->nullable()->after('ended_at');
            $table->unsignedInteger('paused_seconds')->default(0)->after('paused_at');
        });

        $id = config('gap.extension.client_id');
        if (! DB::table('oauth_clients')->where('id', $id)->exists()) {
            DB::table('oauth_clients')->insert([
                'id' => $id,
                'name' => 'Extension Chrome GAP',
                'secret' => null,
                'provider' => null,
                'redirect_uris' => json_encode(['https://'.config('gap.extension.chrome_id').'.chromiumapp.org/']),
                'grant_types' => json_encode(['authorization_code', 'refresh_token']),
                'revoked' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('oauth_clients')->where('id', config('gap.extension.client_id'))->delete();
        Schema::table('time_entries', function (Blueprint $table) {
            $table->dropColumn(['paused_at', 'paused_seconds']);
        });
    }
};
