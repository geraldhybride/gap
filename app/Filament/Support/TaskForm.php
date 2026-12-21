<?php

namespace App\Filament\Support;

use App\Enums\TaskOptionField;
use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Livewire\TaskTimeEntries;
use App\Models\Client;
use App\Models\ClientNote;
use App\Models\HmOrder;
use App\Models\Task;
use App\Models\TaskOption;
use App\Services\Calendar\CalendarSettings;
use App\Services\Commitments\CommitmentPlanner;
use App\Support\Duration;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;

/**
 * Champs d'une tâche (repris de Notion), communs à la fiche et à la saisie rapide. full = tous les champs ; sinon
 * l'essentiel (nom, client, échéance, suivi). Créneau dans Google Agenda (0.4.0) : proposé quand l'agenda est connecté ;
 * il demande une échéance avec heure. Bon de commande (0.11.0) : parmi ceux du client, copiés de HM.
 */
final class TaskForm
{
    public static function components(bool $full = true): array
    {
        $main = [
            TextInput::make('name')->label('Nom')->required()->maxLength(500)->autofocus()->columnSpanFull(),
            self::clientSelect(),
            Select::make('track')->label('Suivi')->options(TaskTrack::class)->default(TaskTrack::Inbox)->required()->native(false),
        ];

        if (! $full) {
            return [Grid::make(2)->schema($main), self::timeSection(false)];
        }

        return [
            Hidden::make('id')->dehydrated(false),
            Grid::make(2)->schema([
                ...$main,
                Select::make('state')->label('État')->options(TaskState::class)->default(TaskState::NotStarted)->required()->native(false),
                self::orderSelect(),
            ]),
            self::commitmentSection(),
            self::timeSection(true),
            // Saisies de temps de la tâche (0.10.4) : liste, ajout, modification, suppression.
            Section::make('Saisies de temps')
                ->icon(Heroicon::OutlinedQueueList)
                ->collapsible()
                ->visible(fn (Get $get) => filled($get('id')))
                ->schema(fn (Get $get) => filled($get('id'))
                    ? [Livewire::make(TaskTimeEntries::class, ['taskId' => (int) $get('id')])->key('task-time-'.$get('id'))]
                    : []),
            Grid::make(2)->schema([
                Select::make('type_id')->label('Type')->options(fn () => TaskOption::choices(TaskOptionField::Type))->native(false),
                Select::make('action_id')->label('Action')->options(fn () => TaskOption::choices(TaskOptionField::Action))->native(false),
                Select::make('channel_id')->label('Canal')->options(fn () => TaskOption::choices(TaskOptionField::Channel))->native(false),
                self::notesSelect(),
                Textarea::make('summary')->label('Résumé')->rows(5)->columnSpanFull(),
            ]),
        ];
    }

    /**
     * Encart « Dates et temps » (0.8.9), mis en exergue (classe gt-time-section de theme.css) : échéance, heure, Quand,
     * temps prévu, créneau Google Agenda et, sur une tâche existante, temps réalisé et lead time.
     */
    private static function timeSection(bool $full): Section
    {
        return Section::make('Dates et temps')
            ->icon(Heroicon::OutlinedClock)
            ->extraAttributes(['class' => 'gt-time-section'])
            ->columns(2)
            ->schema([
                DatePicker::make('due_on')->label('Échéance')->native(false)->displayFormat('d/m/Y')->closeOnDateSelection()
                    ->required(fn (Get $get) => (bool) $get('calendar_wanted')),
                TimePicker::make('due_time')->label('Heure de l\'échéance')->seconds(false)->native(true)
                    ->required(fn (Get $get) => (bool) $get('calendar_wanted')),
                ...($full ? [
                    Select::make('when_id')->label('Quand')->options(fn () => TaskOption::choices(TaskOptionField::When))->native(false),
                    TextInput::make('planned_minutes')->label('Temps prévu')->placeholder('ex. 1h30, 45 min')
                        ->required(fn (Get $get) => filled($get('promised_on')))
                        ->validationMessages(['required' => 'Un engagement demande un temps prévu : sans lui, impossible de savoir s\'il est tenable.'])
                        ->formatStateUsing(fn ($state) => $state ? Duration::format((int) $state) : null)
                        ->dehydrateStateUsing(fn ($state) => Duration::parse($state))
                        ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                            if (filled($value) && Duration::parse((string) $value) === null) {
                                $fail('Durée illisible : écrivez par exemple 1h30, 45 min ou 2h.');
                            }
                        }),
                ] : []),
                Toggle::make('calendar_wanted')->label('Créneau dans Google Agenda')->live()
                    ->helperText('À l\'heure de l\'échéance ; déplacé dans Google, il déplace la tâche.')
                    ->visible(fn () => CalendarSettings::connected()),
                TextInput::make('calendar_minutes')->label('Durée du créneau (minutes)')->numeric()->integer()->minValue(5)->maxValue(1440)
                    ->placeholder('60')
                    ->visible(fn (Get $get) => CalendarSettings::connected() && $get('calendar_wanted')),
                ...($full ? [
                    Text::make(fn (Get $get) => self::spentLine($get('id')))
                        ->visible(fn (Get $get) => filled($get('id')))
                        ->columnSpanFull(),
                ] : []),
            ]);
    }

    /**
     * Engagement client (0.12.0) : date promise, distincte du jour prévu (l'échéance). Changer une date déjà promise
     * demande un motif, gardé dans l'historique. Sur une tâche existante : niveau, compte à rebours, date de début au
     * plus tard et nombre de reports.
     */
    private static function commitmentSection(): Section
    {
        $original = fn (Get $get) => filled($get('id')) ? Task::query()->whereKey($get('id'))->value('promised_on') : null;
        $changed = fn (Get $get) => filled($original($get)) && substr((string) $original($get), 0, 10) !== substr((string) $get('promised_on'), 0, 10);

        return Section::make('Engagement client')
            ->icon(Heroicon::OutlinedFlag)
            ->extraAttributes(['class' => 'gt-commit-section'])
            ->columns(2)
            ->schema([
                DatePicker::make('promised_on')->label('Promis au client le')->native(false)->displayFormat('d/m/Y')->closeOnDateSelection()
                    ->live()
                    ->helperText('Engagement ferme. Il demande un temps prévu ; l\'échéance reste le jour où vous la faites.'),
                TextInput::make('promise_reason')->label('Motif du changement')->maxLength(500)
                    ->placeholder('ex. renégocié avec le client, attente du client')
                    ->visible($changed)
                    ->required($changed)
                    ->dehydrated($changed),
                Text::make(fn (Get $get) => self::commitmentLine($get('id')))
                    ->visible(fn (Get $get) => filled(self::commitmentLine($get('id'))))
                    ->columnSpanFull(),
            ]);
    }

    /** « Tenable · J-5 · à commencer au plus tard le 23/12 · reporté 2 fois » pour une tâche existante engagée. */
    public static function commitmentLine(mixed $id): ?string
    {
        $task = filled($id) ? Task::query()->find($id) : null;
        $item = $task?->commitment();
        if (! $item) {
            return null;
        }
        $reports = $task->commitmentChanges()->whereNotNull('old_promised_on')->count();

        return $item['level']->getLabel().' · '.CommitmentPlanner::countdown($item['days_left'])
            .' · reste à faire '.Duration::format($item['remaining'], '0 min')
            .' · '.($item['start_late'] ? 'aurait déjà dû commencer' : 'à commencer au plus tard le '.$item['latest_start']->format('d/m/Y'))
            .($reports ? ' · reporté '.$reports.' fois' : '');
    }

    /** « Temps réalisé : 1 h 45 · Lead time : 3 j · Créée le 12/12/2026 » pour une tâche existante. */
    public static function spentLine(mixed $id): ?string
    {
        $task = filled($id) ? Task::query()->withSum('timeEntries', 'minutes')->find($id) : null;
        if (! $task) {
            return null;
        }

        return 'Temps réalisé : '.Duration::format((int) $task->time_entries_sum_minutes, '0 min')
            .' · Lead time : '.Duration::long($task->leadMinutes())
            .' · Créée le '.$task->created_at?->format('d/m/Y');
    }

    /** Notes d'intervention liées (0.8.9), parmi celles du client de la tâche. */
    private static function notesSelect(): Select
    {
        return Select::make('note_ids')->label('Notes liées')->multiple()->searchable()
            ->options(fn (Get $get) => filled($get('client_id'))
                ? ClientNote::query()->where('client_id', $get('client_id'))->latestFirst()->limit(300)->get()
                    ->mapWithKeys(fn (ClientNote $n) => [$n->id => $n->occurred_on->format('d/m/Y').' · '.$n->title])->all()
                : [])
            // Modification depuis la Liste : liens lus sur la tâche.
            ->afterStateHydrated(function (Select $component, $state, $record) {
                if ($state === null && $record instanceof Task) {
                    $component->state($record->notes()->pluck('client_notes.id')->all());
                }
            })
            ->placeholder('Aucune')
            ->helperText(fn (Get $get) => filled($get('client_id')) ? 'Notes d\'intervention du client.' : 'Choisissez d\'abord le client.')
            ->columnSpanFull();
    }

    public static function clientSelect(): Select
    {
        return Select::make('client_id')
            ->label('Client')
            ->options(fn () => Client::query()->ordered()->pluck('name', 'id')->all())
            ->searchable()
            ->preload()
            ->native(false)
            ->live()
            // Un bon de commande d'un autre client ne reste pas sur la tâche.
            ->afterStateUpdated(function (Get $get, Set $set, $state) {
                if (filled($get('hm_order_id')) && ! array_key_exists((int) $get('hm_order_id'), self::orderChoices($state))) {
                    $set('hm_order_id', null);
                }
            });
    }

    /**
     * Bon de commande lié (0.11.0) : les bons actifs du client relié à HM (projets Frontiva aux statuts 2, 3 et 4).
     * Caché quand le client n'en a pas et que la tâche n'en porte aucun.
     */
    private static function orderSelect(): Select
    {
        return Select::make('hm_order_id')
            ->label('Bon de commande')
            ->options(fn (Get $get) => self::orderChoices($get('client_id'), $get('hm_order_id')))
            ->searchable()
            ->native(false)
            ->placeholder('Aucun')
            ->helperText('Bons de commande actifs du client dans Frontiva (lus par Hybride Manager).')
            ->visible(fn (Get $get) => filled($get('hm_order_id')) || self::orderChoices($get('client_id')) !== [])
            ->columnSpanFull();
    }

    /** @return array<int, string> bons actifs du client, plus celui déjà lié (même s'il n'est plus actif). */
    public static function orderChoices(mixed $clientId, mixed $current = null): array
    {
        $hmClientId = filled($clientId) ? Client::query()->whereKey($clientId)->value('hm_client_id') : null;

        return HmOrder::query()
            ->where(fn ($query) => $query
                ->where(fn ($q) => $q->where('hm_client_id', $hmClientId ?? 0)->whereNull('missing_since'))
                ->orWhere('id', filled($current) ? (int) $current : 0))
            ->orderBy('number')
            ->get()
            ->mapWithKeys(fn (HmOrder $order) => [$order->id => $order->choiceLabel()])
            ->all();
    }
}
