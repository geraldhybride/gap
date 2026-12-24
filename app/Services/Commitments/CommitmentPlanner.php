<?php

namespace App\Services\Commitments;

use App\Enums\CommitmentLevel;
use App\Models\CalendarEvent;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Support\FrenchHolidays;
use App\Support\WeekDays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Calcul commun de la charge des engagements (0.12.0). Un engagement = une tâche ouverte qui a une date promise au
 * client (promised_on) ; son reste à faire = temps prévu × facteur de correction des estimations (Track::factor(),
 * 0.12.1) − temps déjà saisi.
 *
 * - Capacité : chaque jour ouvré (lundi-vendredi, plus le week-end s'il est affiché dans la Semaine, hors jours fériés
 *   et jours d'absence, CalendarEvent::isAbsence()) à partir
 *   d'aujourd'hui donne Capacity::dayMinutes() selon ses rendez-vous de Google Agenda (hors créneaux des tâches,
 *   journées entières et rendez-vous compris dans le temps réservé, Capacity::isReservedMeeting()) ; aujourd'hui, moins le temps déjà saisi ce jour. Le temps saisi en interne ou sans client
 *   puise d'abord dans le temps réservé de la journée : seul ce qui le dépasse est retiré.
 * - Faisabilité (ordre des dates promises) : pour chaque engagement, le reste à faire de tous ceux dus jusqu'à sa date
 *   (les dépassés d'abord) est comparé à la capacité d'ici là. Marge négative = Intenable ; marge de moins
 *   de 2 h (TIGHT_MINUTES) ou de moins d'un quart de son reste à faire = Serré ; sinon Tenable. Date passée = Dépassé.
 * - « À commencer au plus tard » : la capacité des engagements dépassés est réservée d'abord (dès aujourd'hui), puis
 *   les engagements tenables ou serrés sont placés à rebours, du plus lointain au plus proche, chacun prenant la
 *   capacité restante des jours qui précèdent sa date. Un engagement dépassé ou intenable « aurait déjà dû commencer »
 *   (latest_start = null, start_late = true) : il ne prend pas la place des autres, qui restent tenables.
 *
 * Un seul calcul par requête (current()), oublié dès qu'une tâche, une saisie, un rendez-vous ou un réglage change.
 */
final class CommitmentPlanner
{
    private static ?self $current = null;

    /** Jours explorés pour trouver la première date tenable. */
    public const ADVICE_DAYS = 180;

    /** Marge en dessous de laquelle un engagement est « Serré » (au plus un jour de capacité). */
    public const TIGHT_MINUTES = 120;

    /** @var array<int, array{task: Task, remaining: int, level: CommitmentLevel, slack: int, days_left: int, latest_start: ?CarbonImmutable, start_late: bool}> */
    public array $items = [];

    /** @var array<string, int> capacité en minutes par jour (AAAA-MM-JJ), à partir d'aujourd'hui */
    public array $capacity = [];

    public int $overloadMinutes = 0;

    public function __construct(public readonly CarbonImmutable $today) {}

    public static function current(): self
    {
        return self::$current ??= self::build(CarbonImmutable::today());
    }

    public static function forget(): void
    {
        self::$current = null;
        Track::forget();
    }

    public static function build(CarbonImmutable $today): self
    {
        $plan = new self($today);
        $tasks = self::commitments();

        $last = $tasks->max(fn (Task $t) => $t->promised_on)?->max($today) ?? $today;
        $plan->capacity = self::capacity($today, $last->addWeeks(6));

        $plan->assess($tasks);
        $plan->schedule($tasks);

        return $plan;
    }

    /** @return Collection<int, Task> engagements ouverts, par date promise */
    private static function commitments(): Collection
    {
        return Task::query()->open()->whereNotNull('promised_on')->with('client')->withSum('timeEntries', 'minutes')
            ->orderBy('promised_on')->orderBy('id')->get();
    }

    /**
     * Avant de promettre (0.12.1) : pour un engagement de $plannedMinutes (déjà $loggedMinutes de saisis), la première
     * date tenable qui ne rend intenable aucun autre engagement et n'aggrave pas ceux déjà en alerte, et, pour la date
     * $date demandée, son niveau, les engagements qu'elle ferait basculer (breaks) et ceux qu'elle aggraverait
     * (worsens). $taskId : la tâche modifiée (remplacée dans le calcul).
     *
     * @return array{earliest: ?CarbonImmutable, earliest_level: ?CommitmentLevel, level: ?CommitmentLevel, breaks: list<Task>, worsens: list<Task>, missing: int}
     */
    public static function advise(int $plannedMinutes, ?CarbonImmutable $date, ?int $taskId = null, int $loggedMinutes = 0, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $others = self::commitments()->reject(fn (Task $t) => $taskId !== null && $t->id === $taskId)->values();
        $last = $others->max(fn (Task $t) => $t->promised_on)?->max($today) ?? $today;
        $horizon = $last->max($date ?? $today)->max($today->addDays(self::ADVICE_DAYS))->addWeeks(6);
        $capacity = self::capacity($today, $horizon);

        $base = new self($today);
        $base->capacity = $capacity;
        $base->assess($others);
        $alreadyAlert = collect($base->items)->filter(fn (array $i) => $i['level']->isAlert())->map(fn (array $i) => $i['slack'])->all();

        $virtual = new Task;
        $virtual->setAttribute('id', $taskId ?? 0);
        $virtual->setAttribute('planned_minutes', $plannedMinutes);
        $virtual->setAttribute('time_entries_sum_minutes', $loggedMinutes);

        $try = function (CarbonImmutable $day) use ($today, $capacity, $others, $virtual, $alreadyAlert): array {
            $virtual->setAttribute('promised_on', $day);
            $tasks = $others->push($virtual)->sortBy([['promised_on', 'asc'], ['id', 'asc']])->values();
            $others->pop();
            $plan = new self($today);
            $plan->capacity = $capacity;
            $plan->assess($tasks);
            $mine = $plan->items[$virtual->id];
            $others = collect($plan->items)->reject(fn (array $i, int $id) => $id === $virtual->id);
            $breaks = $others->filter(fn (array $i, int $id) => $i['level']->isAlert() && ! array_key_exists($id, $alreadyAlert))
                ->pluck('task')->values()->all();
            $worsens = $others->filter(fn (array $i, int $id) => array_key_exists($id, $alreadyAlert)
                && $i['level'] !== CommitmentLevel::Overdue && $i['slack'] < $alreadyAlert[$id])
                ->pluck('task')->values()->all();

            return ['level' => $mine['level'], 'breaks' => $breaks, 'worsens' => $worsens, 'missing' => max(0, -$mine['slack'])];
        };

        $earliest = $earliestLevel = null;
        for ($day = $today; $day->lessThanOrEqualTo($today->addDays(self::ADVICE_DAYS)); $day = $day->addDay()) {
            $result = $try($day);
            if (! $result['level']->isAlert() && $result['breaks'] === [] && $result['worsens'] === []) {
                $earliest = $day;
                $earliestLevel = $result['level'];
                break;
            }
        }

        $asked = $date ? $try($date) : null;

        return [
            'earliest' => $earliest,
            'earliest_level' => $earliestLevel,
            'level' => $asked['level'] ?? null,
            'breaks' => $asked['breaks'] ?? [],
            'worsens' => $asked['worsens'] ?? [],
            'missing' => $asked['missing'] ?? 0,
        ];
    }

    /** @return array<string, int> */
    private static function capacity(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $workdays = array_map(fn (int $offset) => $offset + 1, WeekDays::offsets()); // 1 = lundi … 7 = dimanche
        [$allDay, $events] = CalendarEvent::query()->whereNull('task_id')
            ->where('starts_at', '<', $to->addDay())->where('ends_at', '>', $from)->get(['summary', 'starts_at', 'ends_at', 'all_day', 'task_id'])
            ->partition(fn (CalendarEvent $e) => $e->all_day)->all();
        $absences = $allDay->filter(fn (CalendarEvent $e) => $e->isAbsence());
        $events = $events->reject(fn (CalendarEvent $e) => Capacity::isReservedMeeting($e->summary));
        [$external, $internal] = TimeEntry::query()->finished()->with('client')
            ->where('started_at', '>=', $from)->where('started_at', '<', $from->addDay())->get()
            ->partition(fn (TimeEntry $e) => $e->client && ! $e->client->is_internal)
            ->map(fn (Collection $entries) => (int) $entries->sum('minutes'))->all();
        $loggedToday = $external + max(0, $internal - Capacity::reservedMinutes());

        $days = [];
        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            if (! in_array($day->dayOfWeekIso, $workdays, true) || FrenchHolidays::isHoliday($day)
                || $absences->contains(fn (CalendarEvent $e) => $e->starts_at->lessThan($day->addDay()) && $e->ends_at->greaterThan($day))) {
                $days[$day->toDateString()] = 0;

                continue;
            }
            $end = $day->addDay();
            $meetings = (int) $events->sum(function (CalendarEvent $e) use ($day, $end) {
                $start = max($e->starts_at->getTimestamp(), $day->getTimestamp());
                $stop = min($e->ends_at->getTimestamp(), $end->getTimestamp());

                return $stop > $start ? intdiv($stop - $start, 60) : 0;
            });
            $minutes = Capacity::dayMinutes($meetings);
            $days[$day->toDateString()] = $day->equalTo($from) ? max(0, $minutes - $loggedToday) : $minutes;
        }

        return $days;
    }

    /** Capacité cumulée d'aujourd'hui à $day inclus. */
    public function capacityUntil(CarbonImmutable $day): int
    {
        $total = 0;
        foreach ($this->capacity as $date => $minutes) {
            if ($date > $day->toDateString()) {
                break;
            }
            $total += $minutes;
        }

        return $total;
    }

    public static function remaining(Task $task): int
    {
        return max(0, (int) ceil((int) $task->planned_minutes * Track::factor()) - (int) $task->time_entries_sum_minutes);
    }

    /** @param  Collection<int, Task>  $tasks  triées par date promise */
    private function assess(Collection $tasks): void
    {
        $cumulative = 0;
        $tight = min(self::TIGHT_MINUTES, Capacity::dailyMinutes());

        foreach ($tasks as $task) {
            $remaining = self::remaining($task);
            $cumulative += $remaining;
            $overdue = $task->promised_on->lessThan($this->today);
            $slack = $this->capacityUntil($overdue ? $this->today : $task->promised_on) - $cumulative;

            $level = match (true) {
                $overdue => CommitmentLevel::Overdue,
                $slack < 0 => CommitmentLevel::Impossible,
                $slack < $tight || $slack < $remaining / 4 => CommitmentLevel::Tight,
                default => CommitmentLevel::Ok,
            };
            $this->overloadMinutes = max($this->overloadMinutes, -$slack);

            $this->items[$task->id] = [
                'task' => $task,
                'remaining' => $remaining,
                'level' => $level,
                'slack' => $slack,
                'days_left' => (int) $this->today->diffInDays($task->promised_on, false),
                'latest_start' => null,
                'start_late' => false,
            ];
        }
    }

    /** Placement à rebours : « à commencer au plus tard le ». */
    private function schedule(Collection $tasks): void
    {
        $free = $this->capacity;
        $dates = array_keys($free);

        // Les dépassés se font tout de suite : leur reste à faire prend la capacité à partir d'aujourd'hui.
        foreach ($tasks as $task) {
            if ($this->items[$task->id]['level'] !== CommitmentLevel::Overdue) {
                continue;
            }
            $need = $this->items[$task->id]['remaining'];
            foreach ($dates as $date) {
                if ($need <= 0) {
                    break;
                }
                $used = min($free[$date], $need);
                $free[$date] -= $used;
                $need -= $used;
            }
        }

        foreach ($tasks->reverse() as $task) {
            if ($this->items[$task->id]['level']->isAlert()) {
                $this->items[$task->id]['start_late'] = true;

                continue;
            }
            $need = $this->items[$task->id]['remaining'];
            $deadline = $task->promised_on->max($this->today)->toDateString();
            $start = null;

            for ($i = count($dates) - 1; $i >= 0 && $need > 0; $i--) {
                $date = $dates[$i];
                if ($date > $deadline || $free[$date] <= 0) {
                    continue;
                }
                $used = min($free[$date], $need);
                $free[$date] -= $used;
                $need -= $used;
                $start = $date;
            }

            $this->items[$task->id]['latest_start'] = $need > 0 ? null : CarbonImmutable::parse($start ?? $deadline);
            $this->items[$task->id]['start_late'] = $need > 0;
        }
    }

    public function item(Task|int $task): ?array
    {
        return $this->items[$task instanceof Task ? $task->id : $task] ?? null;
    }

    /** Engagements du plus grave au moins grave, puis par date promise. */
    public function sorted(): Collection
    {
        return collect($this->items)->sortBy([
            fn (array $a, array $b) => $a['level']->rank() <=> $b['level']->rank(),
            fn (array $a, array $b) => $a['task']->promised_on <=> $b['task']->promised_on,
        ])->values();
    }

    public function count(?CommitmentLevel $level = null): int
    {
        return $level ? collect($this->items)->where('level', $level)->count() : count($this->items);
    }

    public function remainingTotal(): int
    {
        return (int) collect($this->items)->sum('remaining');
    }

    /** Situation d'ensemble : la plus grave des niveaux, ou null sans engagement. */
    public function worst(): ?CommitmentLevel
    {
        return collect($this->items)->pluck('level')->sortBy(fn (CommitmentLevel $l) => $l->rank())->first();
    }

    public static function toQualify(): int
    {
        return Task::query()->open()->where('to_qualify', true)->count();
    }

    /**
     * Semaines à venir : reste à faire dû dans la semaine (les dépassés comptent dans la première), capacité de la
     * semaine, et cumuls des deux.
     *
     * @return list<array{monday: CarbonImmutable, due: int, capacity: int, due_total: int, capacity_total: int}>
     */
    public function weeks(int $count = 6): array
    {
        $weeks = [];
        $dueTotal = $capacityTotal = 0;
        $monday = $this->today->startOfWeek();

        for ($w = 0; $w < $count; $w++, $monday = $monday->addWeek()) {
            $sunday = $monday->addDays(6);
            $due = (int) collect($this->items)->filter(fn (array $i) => $w === 0
                ? $i['task']->promised_on->lessThanOrEqualTo($sunday)
                : $i['task']->promised_on->betweenIncluded($monday, $sunday))->sum('remaining');
            $capacity = 0;
            foreach ($this->capacity as $date => $minutes) {
                if ($date >= $monday->toDateString() && $date <= $sunday->toDateString()) {
                    $capacity += $minutes;
                }
            }
            $dueTotal += $due;
            $capacityTotal += $capacity;
            $weeks[] = ['monday' => $monday, 'due' => $due, 'capacity' => $capacity, 'due_total' => $dueTotal, 'capacity_total' => $capacityTotal];
        }

        return $weeks;
    }

    /** Couleur de l'étiquette (`gt-promise-…`) : le niveau, ou « today » (ambre, 0.16.3) si promis aujourd'hui et pas en alerte. */
    public static function badge(array $item): string
    {
        return $item['days_left'] === 0 && ! $item['level']->isAlert() ? 'today' : $item['level']->value;
    }

    /** « J-3 », « Aujourd'hui », « Demain », « Dépassé de 2 j ». */
    public static function countdown(int $daysLeft): string
    {
        return match (true) {
            $daysLeft < 0 => 'Dépassé de '.(-$daysLeft).' j',
            $daysLeft === 0 => 'Aujourd\'hui',
            $daysLeft === 1 => 'Demain',
            default => 'J-'.$daysLeft,
        };
    }
}
