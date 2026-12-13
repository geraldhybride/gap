<?php

namespace App\Http\Controllers;

use App\Filament\Pages\Connections;
use App\Http\Controllers\Auth\GoogleController;
use App\Jobs\RefreshCalendar;
use App\Services\Calendar\CalendarSettings;
use App\Services\Calendar\CalendarSync;
use App\Services\Calendar\GoogleCalendar;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Connexion de Google Agenda (Réglages › Connexions) : accord Google avec la portée calendar.events et l'accès hors
 * connexion (jeton de renouvellement, demandé une fois). Même adresse de retour que la connexion à GAP
 * (/auth/google/callback, déjà déclarée dans le client OAuth) : GoogleController::callback() passe la main ici
 * quand la session porte « gap.calendar_connect ». Compte accepté : config('gap.allowed_email') seulement.
 */
class CalendarConnectController extends Controller
{
    public const SESSION_KEY = 'gap.calendar_connect';

    public function connect(Request $request): SymfonyRedirect|RedirectResponse
    {
        if (! Auth::guard(Filament::getPanel('app')->getAuthGuard())->check()) {
            return redirect()->to(Filament::getPanel('app')->getLoginUrl());
        }

        $request->session()->put(self::SESSION_KEY, true);

        return Socialite::driver('google')
            ->scopes(['openid', 'email', GoogleCalendar::SCOPE])
            ->with([
                'access_type' => 'offline',
                'prompt' => 'consent',
                'include_granted_scopes' => 'true',
                'login_hint' => GoogleController::allowedEmail(),
            ])
            ->redirect();
    }

    public function finish(Request $request, CalendarSync $sync): RedirectResponse
    {
        $back = redirect()->to(Connections::getUrl(panel: 'app'));

        if ($request->filled('error')) {
            Notification::make()->title('Connexion de l\'agenda annulée')->warning()->send();

            return $back;
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('La connexion avec Google a échoué')->body('Réessayez.')->danger()->send();

            return $back;
        }

        $email = mb_strtolower(trim((string) $google->getEmail()));
        if ($email !== GoogleController::allowedEmail()) {
            Notification::make()->title('Compte refusé')->body('Seul l\'agenda de '.GoogleController::allowedEmail().' peut être connecté.')->danger()->send();

            return $back;
        }

        $scopes = (array) ($google->approvedScopes ?? []);
        if ($scopes !== [] && ! in_array(GoogleCalendar::SCOPE, $scopes, true)) {
            Notification::make()->title('Accès à l\'agenda non accordé')
                ->body('Cochez l\'accès à Google Agenda dans l\'écran de Google, puis recommencez.')->danger()->send();

            return $back;
        }

        if (! $google->refreshToken) {
            Notification::make()->title('Accès hors connexion non accordé')
                ->body('Retirez GAP des applications de votre compte Google (myaccount.google.com › Sécurité), puis recommencez.')->danger()->send();

            return $back;
        }

        CalendarSettings::connect($google->refreshToken, $email);
        if ($google->token) {
            Cache::put('calendar.access_token', $google->token, max(60, (int) ($google->expiresIn ?? 3600) - 120));
        }

        try {
            $sync->ensureChannel(force: true);
            $result = $sync->pull();
            Notification::make()->title('Google Agenda connecté')->body($result['events'].' rendez-vous lus.')->success()->send();
        } catch (Throwable $e) {
            RefreshCalendar::dispatch();
            Notification::make()->title('Google Agenda connecté, première lecture en échec')->body($e->getMessage())->warning()->send();
        }

        return $back;
    }
}
