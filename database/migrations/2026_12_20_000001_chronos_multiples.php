<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 0.8.0 : plusieurs chronos à la fois, avec pause, et extension Chrome. Une saisie en pause garde `paused_at` (début
 * de la pause en cours) ; `paused_seconds` cumule les pauses terminées, retirées de la durée. Client OAuth fixe de
 * l'extension (public, PKCE), le même que config('gap.extension.client_id'). Valeurs écrites ici en clair : la
 * migration ne dépend pas d'une configuration en cache (premier essai du 18/12/2026 en échec pour cette raison) et
 * peut être relancée (colonnes déjà là).
 */
return new class extends Migration
{
    private const CLIENT_ID = '5abb6b46-4f73-4da8-a9d0-f1ea8ba36690';

    private const CHROME_ID = 'jcpaiojbipgmhdldalbldmojbjibambc';

    public function up(): void
    {
        if (! Schema::hasColumn('time_entries', 'paused_at')) {
            Schema::table('time_entries', function (Blueprint $table) {
                $table->timestamp('paused_at')->nullable()->after('ended_at');
            });
        }
        if (! Schema::hasColumn('time_entries', 'paused_seconds')) {
            Schema::table('time_entries', function (Blueprint $table) {
                $table->unsignedInteger('paused_seconds')->default(0)->after('paused_at');
            });
        }

        if (! DB::table('oauth_clients')->where('id', self::CLIENT_ID)->exists()) {
            DB::table('oauth_clients')->insert([
                'id' => self::CLIENT_ID,
                'name' => 'Extension Chrome GAP',
                'secret' => null,
                'provider' => null,
                'redirect_uris' => json_encode(['https://'.self::CHROME_ID.'.chromiumapp.org/']),
                'grant_types' => json_encode(['authorization_code', 'refresh_token']),
                'revoked' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('oauth_clients')->where('id', self::CLIENT_ID)->delete();
        Schema::table('time_entries', function (Blueprint $table) {
            $table->dropColumn(['paused_at', 'paused_seconds']);
        });
    }
};
