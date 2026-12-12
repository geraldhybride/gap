<?php

namespace App\Filament\Pages\Auth;

use Filament\Facades\Filament;
use Filament\Pages\SimplePage;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Page de connexion : un seul bouton « Se connecter avec Google » (aucun mot de passe). Affiche aussi le message
 * renvoyé par App\Http\Controllers\Auth\GoogleController (refus, annulation).
 */
class GoogleLogin extends SimplePage
{
    protected string $view = 'filament.pages.auth.google-login';

    public function mount(): void
    {
        if (Filament::auth()->check()) {
            redirect()->intended(Filament::getUrl());
        }
    }

    public function getTitle(): string|Htmlable
    {
        return 'Connexion';
    }

    public function getHeading(): string|Htmlable|null
    {
        return 'GAP';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Gérald App · poste de pilotage personnel';
    }

    protected function getViewData(): array
    {
        return [
            'message' => session('auth_message'),
            'googleUrl' => route('auth.google.redirect'),
        ];
    }
}
