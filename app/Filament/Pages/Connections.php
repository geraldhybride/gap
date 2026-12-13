<?php

namespace App\Filament\Pages;

use App\Models\CalendarEvent;
use App\Models\Client;
use App\Models\HmClient;
use App\Models\Task;
use App\Services\Calendar\CalendarSettings;
use App\Services\Calendar\CalendarSync;
use App\Services\Hm\HmSettings;
use App\Services\Hm\HmSyncer;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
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

    protected function getViewData(): array
    {
        $last = HmSettings::lastSync();

        return [
            'url' => HmSettings::url(),
            'configured' => HmSettings::configured(),
            'last' => $last ? $last + ['when' => CarbonImmutable::parse($last['at'])->timezone(config('app.timezone'))->format('d/m/Y à H:i')] : null,
            'count' => HmClient::query()->whereNull('missing_since')->count(),
            'linked' => Client::query()->whereNotNull('hm_client_id')->count(),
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
