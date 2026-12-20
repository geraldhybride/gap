<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\CalendarConnectController;
use App\Http\Controllers\Controller;
use App\Models\AccessEvent;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Connexion par Google, seul moyen d'entrer dans GAP, réservée à l'adresse config('gap.allowed_email').
 * Le compte est créé à la première connexion, puis retrouvé par son identifiant Google. Toute autre adresse est
 * refusée et notée dans le journal (storage/logs). Exception : les adresses de config('gap.connector_emails') passent
 * pour la seule autorisation du connecteur Claude (/oauth/authorize) ; LimitConnectorAccounts ferme ensuite leur session.
 */
class GoogleController extends Controller
{
    public function redirect(): SymfonyRedirect|RedirectResponse
    {
        if (Auth::guard($this->guard())->check()) {
            return redirect()->to(Filament::getPanel('app')->getUrl());
        }

        // Autorisation du connecteur Claude ouverte à d'autres adresses : aucune indication, « hd » cacherait Gmail.
        $email = self::authorizingConnector(request()) && self::connectorEmails() !== [] ? '' : self::allowedEmail();

        return Socialite::driver('google')
            ->scopes(['openid', 'email', 'profile'])
            ->with(array_filter([
                'prompt' => 'select_account',
                // Simples indications pour l'écran de Google ; le vrai contrôle est fait au retour.
                'login_hint' => $email,
                'hd' => str_contains($email, '@') ? substr($email, strpos($email, '@') + 1) : null,
            ]))
            ->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        // Même adresse de retour pour la connexion de Google Agenda (Réglages › Connexions).
        if ($request->session()->pull(CalendarConnectController::SESSION_KEY) && Auth::guard($this->guard())->check()) {
            return app()->call([app(CalendarConnectController::class), 'finish'], ['request' => $request]);
        }

        if (Auth::guard($this->guard())->check()) {
            return redirect()->to(Filament::getPanel('app')->getUrl());
        }

        if ($request->filled('error')) {
            return $this->backToLogin('Connexion Google annulée.', 'warning');
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            report($e);

            return $this->backToLogin('La connexion avec Google a échoué. Réessayez.', 'danger');
        }

        $email = mb_strtolower(trim((string) $google->getEmail()));
        $verified = (bool) ($google->getRaw()['email_verified'] ?? false);

        $main = $email !== '' && $email === self::allowedEmail();

        if ($verified && ! $main && self::isConnectorEmail($email) && ! self::authorizingConnector($request)) {
            Log::warning('Connexion refusée (adresse du connecteur)', ['email' => $email, 'ip' => $request->ip()]);
            AccessEvent::record('login_refused', $request, ['email' => $email]);

            return $this->backToLogin('L\'adresse '.$email.' sert seulement à relier Claude à GAP. Pour ouvrir GAP, utilisez '.self::allowedEmail().'.', 'danger');
        }

        if (! $verified || (! $main && ! self::isConnectorEmail($email))) {
            Log::warning('Connexion refusée', ['email' => $email, 'ip' => $request->ip()]);
            AccessEvent::record('login_refused', $request, ['email' => $email ?: null]);

            return $this->backToLogin('GAP est réservé à un seul compte : l\'adresse '.($email ?: 'utilisée').' n\'est pas autorisée.', 'danger');
        }

        $user = User::query()->where('google_id', $google->getId())->first()
            ?? User::query()->where('email', $email)->first()
            ?? new User(['email' => $email]);

        $user->forceFill([
            'name' => $google->getName() ?: $email,
            'email' => $email,
            'google_id' => $google->getId(),
            'avatar_url' => $google->getAvatar(),
            'last_login_at' => now(),
        ])->save();

        Auth::guard($this->guard())->login($user, remember: $main);
        $request->session()->regenerate();
        Log::info('Connexion', ['email' => $email, 'ip' => $request->ip()]);
        AccessEvent::record($main ? 'login' : 'connector_login', $request, ['email' => $email]);

        return redirect()->intended(Filament::getPanel('app')->getUrl());
    }

    public static function allowedEmail(): string
    {
        return mb_strtolower(trim((string) config('gap.allowed_email')));
    }

    /** @return list<string> Adresses réservées au connecteur Claude, en minuscules. */
    public static function connectorEmails(): array
    {
        $emails = array_map(fn (string $email) => mb_strtolower(trim($email)), explode(',', (string) config('gap.connector_emails')));

        return array_values(array_filter($emails, fn (string $email) => $email !== ''));
    }

    public static function isConnectorEmail(string $email): bool
    {
        return in_array(mb_strtolower(trim($email)), self::connectorEmails(), true);
    }

    /** La connexion en cours vient-elle de la page d'autorisation du connecteur Claude ? */
    private static function authorizingConnector(Request $request): bool
    {
        $intended = (string) $request->session()->get('url.intended');

        return parse_url($intended, PHP_URL_PATH) === route('passport.authorizations.authorize', absolute: false);
    }

    private function backToLogin(string $message, string $level): RedirectResponse
    {
        return redirect()->to(Filament::getPanel('app')->getLoginUrl())
            ->with('auth_message', ['text' => $message, 'level' => $level]);
    }

    private function guard(): string
    {
        return Filament::getPanel('app')->getAuthGuard();
    }
}
