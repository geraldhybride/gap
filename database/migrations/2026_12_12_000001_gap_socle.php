<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Socle de GAP (0.1.0) : connexion par Google (identifiant, avatar, dernière connexion ; plus de mot de passe) et
 * réglages clé => valeur (lien de secours, secours du blocage hors France).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('google_id')->nullable()->unique()->after('email');
            $table->string('avatar_url', 1000)->nullable()->after('google_id');
            $table->timestamp('last_login_at')->nullable()->after('remember_token');
            $table->string('password')->nullable()->change();
        });

        Schema::create('app_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn(['google_id', 'avatar_url', 'last_login_at']);
        });
    }
};
