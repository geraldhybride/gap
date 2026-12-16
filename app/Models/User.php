<?php

namespace App\Models;

use App\Http\Controllers\Auth\GoogleController;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * Compte de GAP : une seule personne (config('gap.allowed_email')), connectée par Google. Pas de mot de passe.
 * L'accès est revérifié à chaque requête : changer l'adresse autorisée ferme aussitôt l'accès aux autres comptes.
 * Jetons OAuth du connecteur Claude (0.5.0) : Laravel Passport (HasApiTokens).
 */
#[Fillable(['name', 'email'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAvatar, OAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'preferences' => 'array',
            'password' => 'hashed',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAllowed();
    }

    /** Seul compte autorisé dans les écrans de GAP. */
    public function isAllowed(): bool
    {
        return mb_strtolower((string) $this->email) === GoogleController::allowedEmail();
    }

    /** Compte qui peut relier Claude à GAP : celui des écrans, ou une adresse de config('gap.connector_emails'). */
    public function canUseConnector(): bool
    {
        return $this->isAllowed() || GoogleController::isConnectorEmail((string) $this->email);
    }

    /** Choix retenu (ex. « tasks.view »), dans users.preferences. */
    public function preference(string $key, mixed $default = null): mixed
    {
        return data_get($this->preferences ?? [], $key, $default);
    }

    public function rememberPreference(string $key, mixed $value): void
    {
        if ($this->preference($key) === $value) {
            return;
        }
        $preferences = $this->preferences ?? [];
        data_set($preferences, $key, $value);
        $this->forceFill(['preferences' => $preferences])->save();
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->avatar_url;
    }
}
