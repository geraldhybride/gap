<?php

namespace App\Services\Stats;

use App\Filament\Resources\ClientNotes\ClientNoteResource;
use App\Filament\Resources\Clients\ClientResource;
use App\Models\ClientNote;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Statistiques › Notes (0.17.2) : notes d'intervention par date d'intervention, et par client. */
class NoteStats extends Report
{
    public function since(): ?CarbonImmutable
    {
        return self::day(ClientNote::query()->min('occurred_on'));
    }

    private function notes(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return ClientNote::query()->where('occurred_on', '>=', $from->toDateString())->where('occurred_on', '<', $to->toDateString())
            ->with('client')->withCount('tasks')->orderByDesc('occurred_on')->get();
    }

    private function notesNow(): Collection
    {
        return once(fn () => $this->notes($this->period->from, $this->period->to));
    }

    public function kpis(): array
    {
        $notes = $this->notesNow();
        // Dates sans heure : jusqu'au même jour compris.
        $before = $this->notes($this->period->previousFrom, $this->period->isCurrent() ? $this->period->previousTo->startOfDay()->addDay()->min($this->period->from) : $this->period->previousTo);
        $total = $notes->count();

        return [
            self::kpi('Notes', (string) $total, 'Par date d\'intervention', $this->delta($total, $before->count()), ClientNoteResource::getUrl()),
            self::kpi('Clients concernés', (string) $notes->unique('client_id')->count()),
            self::kpi('Avec un document', self::rate($notes->filter(fn (ClientNote $n) => filled($n->attachments))->count(), $total)),
            self::kpi('Liées à une tâche', self::rate($notes->where('tasks_count', '>', 0)->count(), $total)),
        ];
    }

    public function blocks(): array
    {
        $rows = array_map(function (array $b) {
            $count = $this->notesNow()->filter(fn (ClientNote $n) => $n->occurred_on >= $b['from'] && $n->occurred_on < $b['to'])->count();

            return ['label' => $b['label'], 'bars' => [[[1, $count]]], 'text' => $count ? (string) $count : ''];
        }, $this->period->buckets());

        return [
            self::bars('Notes, '.$this->period->bucketTitle(), [[1, 'Notes']], $rows),
            self::table('Par client', [['Client'], ['Notes', true], ['Dernière', true]],
                $this->notesNow()->groupBy('client_id')->sortByDesc(fn (Collection $g) => $g->count())
                    ->map(fn (Collection $g) => [
                        ['text' => $g->first()->client->name, 'url' => ClientResource::getUrl('view', ['record' => $g->first()->client])],
                        (string) $g->count(), $g->first()->occurred_on->format('d/m/Y'),
                    ])->values()->all()),
        ];
    }
}
