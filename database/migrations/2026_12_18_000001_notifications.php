<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Étape 7 (0.7.0) : abonnements Web Push des appareils (téléphone installé, ordinateur) et notifications déjà
 * envoyées (une seule fois par clé : « due:12:2026-12-18 09:30 », « timer:5 », « late:2026-12-18 »…).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->char('endpoint_hash', 64)->unique();
            $table->text('endpoint');
            $table->string('public_key', 255);
            $table->string('auth_token', 255);
            $table->string('content_encoding', 20)->default('aes128gcm');
            $table->string('device', 120)->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->unsignedSmallInteger('failures')->default(0);
            $table->timestamps();
        });

        Schema::create('sent_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('key', 191)->unique();
            $table->string('type', 20);
            $table->string('title', 191);
            $table->text('body')->nullable();
            $table->string('url', 300)->nullable();
            $table->unsignedSmallInteger('delivered')->default(0);
            $table->timestamp('created_at')->nullable();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sent_notifications');
        Schema::dropIfExists('push_subscriptions');
    }
};
