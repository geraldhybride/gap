<?php

namespace App\Filament\Pages;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Filament\Pages\Concerns\EditsTasks;
use App\Models\CalendarEvent;
use App\Models\Task;
use App\Services\Calendar\CalendarSettings;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;

/**
 * Tâches, vue Semaine : tâches « En production » groupées par jour d'échéance, du lundi au dimanche (comme la vue
 * « Semaine » de Notion), plus « En retard » et « Sans date » pour la semaine en cours. Les rendez-vous de Google
 * Agenda s'y ajouteront à l'étape 4.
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

    public function mount(): void
    {
        Tasks::remember('semaine');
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

    public function getSubheading(): string|Htmlable|null
    {
        $monday = $this->monday();

        return 'Semaine du '.$monday->translatedFormat('j F').' au '.$monday->addDays(6)->translatedFormat('j F Y');
    }

    protected function getViewData(): array
    {
        $monday = $this->monday();
        $sunday = $monday->addDays(6);
        $today = CarbonImmutable::today();
        $current = $monday->equalTo($today->startOfWeek());

        $base = fn () => Task::query()->with(['client', 'type'])->withSum('timeEntries', 'minutes')->where('track', TaskTrack::InProduction)
            ->where(fn ($q) => $q->whereIn('state', TaskState::open())->orWhere('state', TaskState::Done));

        $week = $base()->whereDate('due_on', '>=', $monday)->whereDate('due_on', '<=', $sunday)
            ->orderBy('due_time')->orderBy('id')->get()->groupBy(fn (Task $t) => $t->due_on->toDateString());

        $events = CalendarEvent::query()->whereNull('task_id')
            ->where('starts_at', '<', $monday->addDays(7))->where('ends_at', '>', $monday)
            ->orderByDesc('all_day')->orderBy('starts_at')->get();

        $days = collect(range(0, 6))->map(fn (int $i) => $monday->addDays($i))->map(fn (CarbonImmutable $day) => [
            'label' => $day->translatedFormat('l j/m'),
            'today' => $day->equalTo($today),
            'tasks' => $week->get($day->toDateString(), collect()),
            'events' => $events->filter(fn (CalendarEvent $e) => $e->starts_at->lessThan($day->addDay()) && $e->ends_at->greaterThan($day))->values(),
        ]);

        return [
            'days' => $days->all(),
            'calendar' => CalendarSettings::connected(),
            'current' => $current,
            'late' => $current ? $base()->open()->whereDate('due_on', '<', $monday)->orderBy('due_on')->get() : collect(),
            'undated' => $current ? $base()->open()->whereNull('due_on')->orderBy('id')->get() : collect(),
        ];
    }
}
