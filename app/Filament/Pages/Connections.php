<?php

namespace App\Filament\Pages;

use App\Models\AppSetting;
use App\Models\CalendarEvent;
use App\Models\Client;
use App\Models\HmClient;
use App\Models\Task;
use App\Models\User;
use App\Services\Calendar\CalendarSettings;
use App\Services\Calendar\CalendarSync;
use App\Services\Hm\HmSettings;
use App\Services\Hm\HmSyncer;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Client as OAuthClient;
use Throwable;

/**
 * Réglages › Connexions : Hybride Manager (adresse et clé de l'API en lecture, chiffrée, jamais réaffichée ;
 * relecture des clients). Google Agenda, Claude et WhatsApp s'y ajouteront aux étapes suivantes.
 */
class Connections extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static ?string $navigationLabel = 'Connexions';

    protected static ?string $title = 'Connexions';

    protected static ?string $slug = 'reglages/connexions';

    protected static ?int $navigationSort = 75;

    protected string $view = 'filament.pages.connections';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('calendarConnect')->label(fn () => CalendarSettings::connected() ? 'Reconnecter Google Agenda' : 'Connecter Google Agenda')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color(fn () => CalendarSettings::connected() ? 'gray' : 'primary')
                ->url(fn () => route('calendar.connect')),
            Action::make('calendarSync')->label('Relire l\'agenda')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->visible(fn () => CalendarSettings::connected())
                ->action(function () {
                    try {
                        $r = app(CalendarSync::class)->pull();
                        Notification::make()->title($r['events'].' rendez-vous lus')->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title('Lecture impossible')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('calendarDisconnect')->label('Déconnecter l\'agenda')->icon(Heroicon::OutlinedXMark)->color('danger')
                ->visible(fn () => CalendarSettings::connected())
                ->requiresConfirmation()
                ->modalHeading('Déconnecter Google Agenda ?')
                ->modalDescription('GAP n\'aura plus accès à l\'agenda. Les créneaux déjà créés restent dans Google, mais ne suivent plus les tâches.')
                ->action(function () {
                    app(CalendarSync::class)->disconnect();
                    Notification::make()->title('Google Agenda déconnecté')->success()->send();
                }),
            Action::make('claudeRevoke')->label('Couper Claude')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                ->visible(fn () => self::claudeConnections() !== [])
                ->requiresConfirmation()
                ->modalHeading('Couper des connexions de Claude ?')
                ->modalDescription('Les jetons des connexions cochées sont révoqués : il faudra les reconnecter (et les autoriser) pour accéder de nouveau à GAP. Les autres restent actives.')
                ->schema([
                    CheckboxList::make('connections')->label('Connexions à couper')->required()->bulkToggleable()
                        ->options(fn () => collect(self::claudeConnections())
                            ->mapWithKeys(fn (array $c) => [$c['key'] => "{$c['name']} ({$c['account']}), autorisé le {$c['since']}"])->all()),
                ])
                ->action(function (array $data) {
                    self::revoke($data['connections']);
                    Notification::make()->title('Connexions de Claude coupées')->success()->send();
                }),
            Action::make('extensionDownload')->label('Télécharger l\'extension')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->url(fn () => route('extension.download')),
            Action::make('extensionRevoke')->label('Couper l\'extension')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                ->visible(fn () => self::extensionConnections() !== [])
                ->requiresConfirmation()
                ->modalHeading('Couper l\'extension Chrome ?')
                ->modalDescription('L\'extension ne pourra plus lire ni changer les chronos : il faudra la reconnecter. Les chronos ouverts restent ouverts dans GAP.')
                ->action(function () {
                    self::revoke(array_column(self::extensionConnections(), 'key'));
                    Notification::make()->title('Extension Chrome coupée')->success()->send();
                }),
            Action::make('hmSettings')->label('Régler Hybride Manager')->icon(Heroicon::OutlinedKey)->color('gray')
                ->fillForm(fn () => ['url' => HmSettings::url()])
                ->schema([
                    TextInput::make('url')->label('Adresse de Hybride Manager')->url()->required(),
                    TextInput::make('key')->label('Clé de l\'API')->password()->revealable(false)
                        ->helperText('Créée dans Hybride Manager par « php artisan gap:cle-api ». Vide : clé actuelle gardée.'),
                ])
                ->action(function (array $data) {
                    HmSettings::setUrl($data['url']);
                    if (filled($data['key'] ?? null)) {
                        HmSettings::setApiKey($data['key']);
                    }
                    Notification::make()->title('Réglages enregistrés')->success()->send();
                }),
            Action::make('hmSync')->label('Relire les clients de HM')->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn () => HmSettings::configured())
                ->action(function () {
                    try {
                        $r = app(HmSyncer::class)->sync();
                        Notification::make()->title("{$r['read']} clients lus ({$r['created']} nouveaux)")->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title('Lecture impossible')->body($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }

    /**
     * Connexions actives du connecteur : une par client OAuth (organisation Claude, Claude Code…) et par compte de GAP,
     * ayant un jeton non révoqué (jeton d'accès valable ou renouvelable). L'extension Chrome est à part.
     *
     * @return list<array{key: string, name: string, account: string, since: string, last: string}>
     */
    public static function claudeConnections(): array
    {
        return self::connections(fn ($q) => $q->where('t.client_id', '!=', config('gap.extension.client_id')));
    }

    /** Connexions actives de l'extension Chrome des chronos (0.8.0), une par compte. */
    public static function extensionConnections(): array
    {
        return self::connections(fn ($q) => $q->where('t.client_id', config('gap.extension.client_id')));
    }

    /** @return list<array{key: string, name: string, account: string, since: string, last: string}> */
    private static function connections(callable $scope): array
    {
        $rows = DB::table('oauth_access_tokens as t')
            ->leftJoin('oauth_refresh_tokens as r', 'r.access_token_id', '=', 't.id')
            ->where('t.revoked', false)
            ->where(fn ($q) => $q->where('t.expires_at', '>', now())->orWhere(fn ($q) => $q->where('r.revoked', false)->where('r.expires_at', '>', now())))
            ->where($scope)
            ->groupBy('t.client_id', 't.user_id')
            ->selectRaw('t.client_id, t.user_id, MIN(t.created_at) as since, MAX(t.created_at) as last')
            ->get();
        $names = OAuthClient::query()->whereIn('id', $rows->pluck('client_id'))->pluck('name', 'id');
        $accounts = User::query()->whereIn('id', $rows->pluck('user_id'))->pluck('email', 'id');
        $format = fn ($at) => CarbonImmutable::parse($at)->timezone(config('app.timezone'))->format('d/m/Y à H:i');

        return $rows->map(fn ($r) => [
            'key' => $r->client_id.'|'.$r->user_id,
            'name' => (string) ($names[$r->client_id] ?? 'Client inconnu'),
            'account' => (string) ($accounts[$r->user_id] ?? 'compte inconnu'),
            'since' => $format($r->since),
            'last' => $format($r->last),
        ])->all();
    }

    /** Révoque les jetons (et renouvellements) des connexions « client|compte » données. */
    private static function revoke(array $keys): void
    {
        $ids = DB::table('oauth_access_tokens')->where('revoked', false)->get(['id', 'client_id', 'user_id'])
            ->filter(fn ($t) => in_array($t->client_id.'|'.$t->user_id, $keys, true))->pluck('id');
        DB::table('oauth_access_tokens')->whereIn('id', $ids)->update(['revoked' => true]);
        DB::table('oauth_refresh_tokens')->whereIn('access_token_id', $ids)->update(['revoked' => true]);
    }

    protected function getViewData(): array
    {
        $lastCall = AppSetting::get('mcp.last_call');

        $last = HmSettings::lastSync();

        return [
            'url' => HmSettings::url(),
            'configured' => HmSettings::configured(),
            'last' => $last ? $last + ['when' => CarbonImmutable::parse($last['at'])->timezone(config('app.timezone'))->format('d/m/Y à H:i')] : null,
            'count' => HmClient::query()->whereNull('missing_since')->count(),
            'linked' => Client::query()->whereNotNull('hm_client_id')->count(),
            'claude' => [
                'url' => url('/mcp'),
                'connections' => self::claudeConnections(),
                'last' => $lastCall ? $lastCall + ['when' => CarbonImmutable::parse($lastCall['at'])->timezone(config('app.timezone'))->format('d/m/Y à H:i')] : null,
            ],
            'extension' => [
                'connections' => self::extensionConnections(),
                'last' => ($at = AppSetting::get('extension.last_call')) ? CarbonImmutable::parse($at)->timezone(config('app.timezone'))->format('d/m/Y à H:i') : null,
                'id' => config('gap.extension.chrome_id'),
            ],
            'calendar' => [
                'connected' => CalendarSettings::connected(),
                'account' => CalendarSettings::account(),
                'last' => ($sync = CalendarSettings::lastSync()) ? $sync + ['when' => CarbonImmutable::parse($sync['at'])->timezone(config('app.timezone'))->format('d/m/Y à H:i')] : null,
                'channel' => ($channel = CalendarSettings::channel()) ? CarbonImmutable::parse($channel['expires_at'])->timezone(config('app.timezone'))->format('d/m/Y à H:i') : null,
                'events' => CalendarEvent::query()->count(),
                'slots' => Task::query()->whereNotNull('calendar_event_id')->count(),
                'window' => CalendarSync::DAYS_BEFORE.' jours avant, '.CalendarSync::DAYS_AFTER.' jours après aujourd\'hui',
            ],
        ];
    }
}
