<?php

namespace App\Filament\Support;

use App\Models\Client;
use App\Models\Task;
use App\Services\Time\TimeTracker;
use App\Support\Duration;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Throwable;

/** Actions de temps communes : démarrer le chrono d'une tâche, saisir du temps à la main. */
final class TimeActions
{
    /** Démarre le chrono de la tâche (ou reprend le sien) et prévient ; les autres chronos continuent. */
    public static function start(Task $task): void
    {
        $entry = app(TimeTracker::class)->start($task);
        $others = app(TimeTracker::class)->open()->where('id', '!=', $entry->id)->count();
        Notification::make()->title(($entry->wasRecentlyCreated ? 'Chrono démarré : ' : 'Chrono repris : ').$task->name)
            ->body(match ($others) {
                0 => null,
                1 => 'Un autre chrono est ouvert.',
                default => $others.' autres chronos sont ouverts.',
            })
            ->success()->send();
    }

    /** Action de ligne (liste des tâches) : démarrer le chrono. */
    public static function startAction(): Action
    {
        return Action::make('startTimer')->label('Démarrer le chrono')->icon(Heroicon::OutlinedPlay)->color('gray')
            ->action(function (Task $record, $livewire) {
                self::start($record);
                $livewire->dispatch('gap-timer-changed');
            });
    }

    /** Choix d'une tâche par son nom, les plus récentes d'abord. */
    public static function taskSelect(): Select
    {
        return Select::make('task_id')->label('Tâche')->searchable()->live()
            ->getSearchResultsUsing(fn (string $search) => Task::query()->with('client')->where('name', 'like', "%{$search}%")
                ->orderByDesc('updated_at')->limit(30)->get()->mapWithKeys(fn (Task $t) => [$t->id => $t->name.($t->client ? ' · '.$t->client->name : '')])->all())
            ->getOptionLabelUsing(fn ($value) => Task::find($value)?->name);
    }

    /** Champs d'une saisie à la main ; $withTarget = choisir la tâche ou le client (écran Saisies). */
    public static function logSchema(bool $withTarget = false, ?bool $billable = null): array
    {
        return [
            ...($withTarget ? [
                self::taskSelect()
                    ->helperText('Vide : temps passé pour un client, sans tâche.'),
                Select::make('client_id')->label('Client')->options(fn () => Client::query()->ordered()->pluck('name', 'id')->all())
                    ->searchable()->visible(fn (Get $get) => blank($get('task_id')))->required(fn (Get $get) => blank($get('task_id'))),
            ] : []),
            DatePicker::make('day')->label('Jour')->native(false)->displayFormat('d/m/Y')->default(today())->required()->maxDate(today()),
            TimePicker::make('start_time')->label('Début (facultatif)')->seconds(false),
            TextInput::make('duration')->label('Durée')->placeholder('1h30, 45, 2:15')->required()
                ->rule(fn () => function (string $attribute, $value, $fail) {
                    if (! Duration::parse($value)) {
                        $fail('Durée illisible : écrire par exemple 1h30, 45 ou 2:15.');
                    }
                }),
            Toggle::make('billable')->label('Facturable')->default($billable ?? true)->inline(false),
            TextInput::make('note')->label('Note')->maxLength(500)->columnSpanFull(),
        ];
    }

    /** Enregistre une saisie à la main depuis les données du formulaire. */
    public static function saveLog(array $data, ?Task $task = null): void
    {
        $task ??= isset($data['task_id']) && $data['task_id'] ? Task::find($data['task_id']) : null;
        $client = $task ? null : Client::find($data['client_id'] ?? null);

        try {
            $entry = app(TimeTracker::class)->log($task, $client, CarbonImmutable::parse($data['day'])->startOfDay(),
                (int) Duration::parse($data['duration']), (bool) $data['billable'], $data['note'] ?? null,
                filled($data['start_time'] ?? null) ? substr($data['start_time'], 0, 5) : null);
            Notification::make()->title(Duration::format($entry->minutes).' saisies : '.$entry->label())->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('Saisie impossible')->body($e->getMessage())->danger()->send();
        }
    }

    /** Action de ligne (liste des tâches) : saisir du temps à la main. */
    public static function logAction(): Action
    {
        return Action::make('logTime')->label('Saisir du temps')->icon(Heroicon::OutlinedClock)
            ->modalHeading(fn (Task $record) => 'Temps passé : '.$record->name)->modalWidth('lg')
            ->modalSubmitActionLabel('Enregistrer')
            ->schema(fn (Task $record) => self::logSchema(billable: TimeTracker::defaultBillable($record->client)))
            ->action(fn (Task $record, array $data, $livewire) => self::saveLog($data, $record));
    }
}
