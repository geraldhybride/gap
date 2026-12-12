<?php

namespace App\Filament\Pages;

use App\Models\Client;
use App\Models\HmClient;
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
        ];
    }
}
