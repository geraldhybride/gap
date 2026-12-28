<?php

namespace App\Filament\Pages;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Pages\Concerns\EditsTasks;
use App\Models\CalendarEvent;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Services\Calendar\CalendarSettings;
use App\Services\Commitments\CommitmentPlanner;
use App\Support\FrenchHolidays;
use App\Support\WeekDays;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/**
 * Tâches, vue Semaine : tâches « En production » groupées par jour d'échéance, du lundi au vendredi (samedi et
 * dimanche ajoutés dans Réglages › Tâches, App\Support\WeekDays ; un jour masqué qui a des tâches s'affiche quand
 * même), avec les rendez-vous de Google Agenda, et en tête de chaque jour le temps prévu de ses tâches et le temps saisi
 * ce jour-là (0.8.7 ; 0.16.6 : toutes les saisies, dont la part hors des tâches de ce jour), plus « En retard » et « Sans date » pour la semaine en cours.
 * Colonne « À planifier » (0.8.3) : glisser une carte sur un jour lui donne cette échéance et la passe En production ;
 * la reposer dans « À planifier » la remet À planifier, sans échéance (0.8.5). Avec Ctrl (ou Alt) enfoncé au dépôt, une
 * copie est déposée et l'original reste (0.10.1). Ordre dans un jour et dans « À planifier » : glisser-déposer
 * (0.10.3, week_order), puis heure ; une carte dont l'échéance change autrement perd son rang (modèle Task).
 * 0.12.0 : en tête de chaque jour à venir, sa capacité de production (CommitmentPlanner) et les engagements promis ce
 * jour-là ; glisser une carte ne change que le jour prévu, jamais la date promise.
 */
class TaskWeek extends Page
{
    use EditsTasks;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Semaine';

    protected static ?string $title = 'Tâches';

    protected static ?string $slug = 'taches/semaine';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.task-week';

    /** Lundi de la semaine affichée (AAAA-MM-JJ), vide = semaine en cours. */
    #[Url(as: 'du')]
    public ?string $from = null;

    /** À chaque requête (semaine changée comprise) : /taches ramènera ici. */
    public function dehydrate(): void
    {
        Tasks::remember('semaine', ['du' => $this->from]);
    }

    public function monday(): CarbonImmutable
    {
        try {
            $day = $this->from ? CarbonImmutable::parse($this->from) : CarbonImmutable::today();
        } catch (\Throwable) {
            $day = CarbonImmutable::today();
        }

        return $day->startOfWeek();
    }

    public function shift(int $weeks): void
    {
        $monday = $this->monday()->addWeeks($weeks);
        $this->from = $monday->equalTo(CarbonImmutable::today()->startOfWeek()) ? null : $monday->toDateString();
    }

    /**
     * Carte déposée sur un jour (AAAA-MM-JJ) : échéance de ce jour, En production ; « plan » : À planifier, sans date.
     * $order (0.10.3) : identifiants des cartes du jour dans l'ordre voulu, carte déposée comprise → rang week_order.
     */
    public function moveTo(int $task, string $day, array $order = []): void
    {
        if ($changes = self::dropChanges($day)) {
            $record = Task::findOrFail($task);
            $record->update($changes);
            self::applyOrder($day, $order, $record->id);
        }
    }

    /**
     * Carte déposée avec Ctrl (ou Alt) enfoncé (0.10.1) : une copie va sur ce jour, l'original ne bouge pas. Dans
     * $order (0.10.3), 0 marque la place de la copie.
     */
    public function copyTo(int $task, string $day, array $order = []): void
    {
        if ($changes = self::dropChanges($day)) {
            $copy = Task::findOrFail($task)->duplicate($changes);
            self::applyOrder($day, array_map(fn ($id) => (int) $id === 0 ? $copy->id : $id, $order), $copy->id);
            Notification::make()->title('Copiée : '.$copy->name)->success()->send();
        }
    }

    /** Rangs du jour (ou de « À planifier ») si la carte déposée figure dans l'ordre envoyé. */
    private static function applyOrder(string $day, array $order, int $dropped): void
    {
        if (! in_array($dropped, array_map('intval', $order), true)) {
            return;
        }
        Task::applyOrder($order, 'week_order', $day === 'plan'
            ? fn ($q) => $q->where('track', TaskTrack::ToPlan)
            : fn ($q) => $q->where('track', TaskTrack::InProduction)->whereDate('due_on', $day));
    }

    /** Champs donnés par la colonne de dépôt, ou null si le jour n'est pas valable. */
    private static function dropChanges(string $day): ?array
    {
        if ($day === 'plan') {
            return ['track' => TaskTrack::ToPlan, 'due_on' => null];
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $day);
        } catch (\Throwable) {
            return null;
        }

        return ['track' => TaskTrack::InProduction, 'due_on' => $date->toDateString()];
    }

    /** « 21 – 25 décembre 2026 », « 28 décembre 2026 – 1er janvier 2027 » : du premier au dernier jour affiché. */
    public static function rangeLabel(CarbonImmutable $first, CarbonImmutable $last): string
    {
        $day = fn (CarbonImmutable $d) => $d->day === 1 ? '1er' : (string) $d->day;

        return match (true) {
            $first->year !== $last->year => $day($first).' '.$first->translatedFormat('F Y').' – '.$day($last).' '.$last->translatedFormat('F Y'),
            $first->month !== $last->month => $day($first).' '.$first->translatedFormat('F').' – '.$day($last).' '.$last->translatedFormat('F Y'),
            default => $day($first).' – '.$day($last).' '.$last->translatedFormat('F Y'),
        };
    }

    protected function getViewData(): array
    {
        $monday = $this->monday();
        $sunday = $monday->addDays(6);
        $today = CarbonImmutable::today();
        $current = $monday->equalTo($today->startOfWeek());

        $base = fn () => Task::query()->with(['client', 'type', 'openTimer', 'hmOrder', 'project', 'notes:id,title'])->withSum('timeEntries', 'minutes')->where('track', TaskTrack::InProduction)
            ->where(fn ($q) => $q->whereIn('state', TaskState::open())->orWhere('state', TaskState::Done));

        $week = $base()->whereDate('due_on', '>=', $monday)->whereDate('due_on', '<=', $sunday)
            ->orderByRaw('week_order IS NULL')->orderBy('week_order')->orderBy('due_time')->orderBy('id')->get()->groupBy(fn (Task $t) => $t->due_on->toDateString());

        $events = CalendarEvent::query()->whereNull('task_id')
            ->where('starts_at', '<', $monday->addDays(7))->where('ends_at', '>', $monday)
            ->orderByDesc('all_day')->orderBy('starts_at')->get();

        $logged = TimeEntry::query()->finished()
            ->where('started_at', '>=', $monday)->where('started_at', '<', $monday->addDays(7))
            ->get(['task_id', 'started_at', 'minutes'])
            ->groupBy(fn (TimeEntry $e) => $e->started_at->toDateString());

        $plan = CommitmentPlanner::current();
        $promised = collect($plan->items)->groupBy(fn (array $i) => $i['task']->promised_on->toDateString());

        $shown = WeekDays::offsets();
        $days = collect(range(0, 6))
            ->filter(fn (int $i) => in_array($i, $shown, true) || $week->has($monday->addDays($i)->toDateString()))
            ->map(fn (int $i) => $monday->addDays($i))->map(fn (CarbonImmutable $day) => [
                'date' => $day->toDateString(),
                'label' => $day->translatedFormat('l j/m'),
                'today' => $day->equalTo($today),
                'tasks' => $week->get($day->toDateString(), collect()),
                'planned' => (int) $week->get($day->toDateString(), collect())->sum('planned_minutes'),
                'logged' => (int) $logged->get($day->toDateString(), collect())->sum('minutes'),
                // 0.16.6 : part du temps saisi ce jour-là hors des tâches de ce jour (autre jour, imprévu, sans tâche).
                'loggedOutside' => (int) $logged->get($day->toDateString(), collect())
                    ->whereNotIn('task_id', $week->get($day->toDateString(), collect())->pluck('id')->all())->sum('minutes'),
                'capacity' => $plan->capacity[$day->toDateString()] ?? null,
                // 0.12.8 : en-tête plus clair. Prévu client = tâches ouvertes d'un client externe, comparées à la
                // capacité de production client (aujourd'hui : capacité restante, donc reste à faire).
                'clientPlanned' => (int) $week->get($day->toDateString(), collect())
                    ->filter(fn (Task $t) => $t->state->isOpen() && $t->client && ! $t->client->is_internal)->sum('planned_minutes'),
                'holiday' => FrenchHolidays::isHoliday($day),
                'absence' => $events->contains(fn (CalendarEvent $e) => $e->isAbsence() && $e->starts_at->lessThan($day->addDay()) && $e->ends_at->greaterThan($day)),
                'future' => $day->greaterThan($today),
                'promised' => $promised->get($day->toDateString(), collect()),
                'events' => $events->filter(fn (CalendarEvent $e) => $e->starts_at->lessThan($day->addDay()) && $e->ends_at->greaterThan($day))->values(),
            ]);

        $last = CarbonImmutable::parse($days->last()['date']);

        return [
            'days' => $days->values()->all(),
            'range' => self::rangeLabel($monday, $last),
            'weekNumber' => $monday->isoWeek(),
            'previous' => self::rangeLabel($monday->subWeek(), $last->subWeek()),
            'next' => self::rangeLabel($monday->addWeek(), $last->addWeek()),
            'toPlan' => Task::query()->with(['client', 'type', 'openTimer', 'hmOrder', 'project', 'notes:id,title'])->withSum('timeEntries', 'minutes')->open()
                ->where('track', TaskTrack::ToPlan)
                ->orderByRaw('week_order IS NULL')->orderBy('week_order')->orderByRaw("CASE state WHEN 'urgent' THEN 0 ELSE 1 END")->orderByRaw('due_on IS NULL')->orderBy('due_on')->orderBy('id')->get(),
            'calendar' => CalendarSettings::connected(),
            'current' => $current,
            'late' => $current ? $base()->open()->whereDate('due_on', '<', $monday)->orderBy('due_on')->get() : collect(),
            'undated' => $current ? $base()->open()->whereNull('due_on')->orderBy('id')->get() : collect(),
        ];
    }
}
