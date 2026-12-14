<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notes d'intervention des clients (0.7.8) : historique daté, contenu mis en forme (HTML de l'éditeur de Filament,
 * nettoyé à l'affichage) et pièces jointes privées (disque local, storage/app/private/notes/{client}).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->date('occurred_on');
            $table->string('title');
            $table->longText('body')->nullable();
            // Chemins des fichiers sur le disque local, et leurs noms d'origine (chemin => nom).
            $table->json('attachments')->nullable();
            $table->json('attachment_names')->nullable();
            $table->timestamps();

            $table->index(['client_id', 'occurred_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_notes');
    }
};
