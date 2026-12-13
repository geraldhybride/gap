<?php

namespace App\Mcp\Tools;

use App\Models\CalendarEvent;
use App\Services\Calendar\CalendarSettings;
use App\Services\Calendar\CalendarSync;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Agenda')]
#[Description('Rendez-vous de Google Agenda de Gérald (copie tenue par GAP), du jour ou d\'une période de 31 jours au plus. Les créneaux posés pour des tâches de GAP portent leur tache_id.')]
#[IsReadOnly]
#[IsIdempotent]
class AgendaTool extends GapTool
{
    protected string $name = 'agenda';

    public function schema(JsonSchema $schema): array
    {
        return [
            'du' => $schema->string()->description('Premier jour, AAAA-MM-JJ ou JJ/MM/AAAA (aujourd\'hui par défaut).'),
            'au' => $schema->string()->description('Dernier jour inclus (par défaut le même jour que « du »).'),
        ];
    }

    public function handle(Request $request): Response
    {
        if (! CalendarSettings::connected()) {
            return Response::error('Google Agenda n\'est pas connecté à GAP (Réglages › Connexions).');
        }

        $from = self::parseDate($request->get('du'));
        $to = self::parseDate($request->get('au'));
        if ($from === false || $to === false) {
            return Response::error('Date illisible : utilisez AAAA-MM-JJ ou JJ/MM/AAAA.');
        }
        $from ??= today()->toImmutable();
        $to ??= $from;
        if ($to->lessThan($from) || $from->diffInDays($to) > 31) {
            return Response::error('Période invalide : « au » doit suivre « du », 31 jours au plus.');
        }

        $events = CalendarEvent::query()->where('starts_at', '<', $to->addDay())->where('ends_at', '>', $from)
            ->orderBy('starts_at')->get();
        [$windowFrom, $windowTo] = CalendarSync::window();

        return self::json(array_filter([
            'du' => self::date($from),
            'au' => self::date($to),
            'nombre' => $events->count(),
            'attention' => $from->lessThan($windowFrom) || $to->greaterThan($windowTo)
                ? 'GAP ne garde l\'agenda que du '.self::date($windowFrom).' au '.self::date($windowTo).'.' : null,
            'rendez_vous' => $events->map(fn (CalendarEvent $e) => array_filter([
                'jour' => self::date($e->starts_at),
                'heure' => $e->timeLabel(),
                'titre' => $e->summary,
                'lieu' => $e->location,
                'tache_id' => $e->task_id,
            ], fn ($v) => $v !== null))->all(),
        ], fn ($v) => $v !== null));
    }
}
