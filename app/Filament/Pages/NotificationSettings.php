<?php

namespace App\Filament\Pages;

use App\Models\AppSetting;
use App\Models\PushSubscription;
use App\Models\SentNotification;
use App\Services\Push\Notifier;
use App\Services\Push\PushKeys;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Throwable;

/**
 * Réglages › Mobile et notifications (0.7.0) : installer GAP sur le téléphone (PWA), abonner l'appareil aux
 * notifications (public/js/gap/push.js → PushSubscriptionController), appareils abonnés, types de notifications,
 * essai et dernières notifications envoyées.
 */
class NotificationSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static ?string $navigationLabel = 'Mobile et notifications';

    protected static ?string $title = 'Mobile et notifications';

    protected static ?string $slug = 'reglages/notifications';

    protected static ?int $navigationSort = 76;

    protected string $view = 'filament.pages.notification-settings';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('test')->label('Envoyer un essai')->icon(Heroicon::OutlinedBellAlert)
                ->disabled(fn () => ! PushSubscription::query()->exists())
                ->action(function () {
                    $sent = app(Notifier::class)->notify('test', 'test:'.now()->format('Y-m-d H:i:s').':'.random_int(0, 9999),
                        'Essai de GAP', 'Les notifications arrivent bien sur cet appareil.', '/reglages/notifications');
                    $sent && $sent->delivered > 0
                        ? Notification::make()->success()->title('Notification envoyée')->body($sent->delivered.' appareil(s) touché(s).')->send()
                        : Notification::make()->danger()->title('Aucun appareil touché')->body('Réactivez les notifications sur l\'appareil.')->send();
                }),
            Action::make('types')->label('Choisir les notifications')->icon(Heroicon::OutlinedAdjustmentsHorizontal)->color('gray')
                ->fillForm(fn () => ['types' => array_values(array_diff(Notifier::enabledTypes(), ['test']))])
                ->schema([
                    CheckboxList::make('types')->label('Notifications envoyées')
                        ->options(collect(Notifier::TYPES)->except('test')->map(fn (array $t) => $t[0])->all())
                        ->descriptions(collect(Notifier::TYPES)->except('test')->map(fn (array $t) => $t[1])->all()),
                ])
                ->action(function (array $data) {
                    AppSetting::put(Notifier::SETTING, array_values($data['types'] ?? []));
                    Notification::make()->success()->title('Choix enregistré')->send();
                }),
        ];
    }

    public function removeDevice(int $id): void
    {
        PushSubscription::query()->whereKey($id)->delete();
        Notification::make()->success()->title('Appareil retiré')->send();
    }

    /** Clé publique VAPID ; null (message à l'écran) si le serveur ne sait pas créer les clés. */
    private function publicKey(): ?string
    {
        try {
            return PushKeys::publicKey();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    protected function getViewData(): array
    {
        return [
            'publicKey' => $this->publicKey(),
            'devices' => PushSubscription::query()->orderByDesc('updated_at')->get()->map(fn (PushSubscription $s) => [
                'id' => $s->id,
                'device' => $s->device ?: 'Appareil',
                'since' => $s->created_at->format('d/m/Y'),
                'last' => $s->last_success_at?->format('d/m/Y à H:i'),
                'failing' => $s->failures > 0,
            ])->all(),
            'types' => collect(Notifier::TYPES)->except('test')->map(fn (array $t, string $k) => ['label' => $t[0], 'on' => Notifier::isEnabled($k)])->all(),
            'recent' => SentNotification::query()->latest('id')->take(8)->get()->map(fn (SentNotification $n) => [
                'when' => $n->created_at->format('d/m H:i'),
                'type' => Notifier::TYPES[$n->type][0] ?? $n->type,
                'title' => $n->title,
                'delivered' => $n->delivered,
            ])->all(),
        ];
    }
}
