<?php

namespace App\Mcp\Tools;

use App\Enums\ProjectStatus;
use App\Models\Client;
use App\Models\Project;
use App\Support\Duration;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Lister les projets')]
#[Description('Projets de GAP (un projet regroupe des tâches et des notes d\'un seul client), avec leur numéro (projet_id), leur statut, leur avancement, le temps passé et prévu. Les tâches d\'un projet : « lister_taches » avec projet_id.')]
#[IsReadOnly]
#[IsIdempotent]
class ListerProjetsTool extends GapTool
{
    protected string $name = 'lister_projets';

    public function schema(JsonSchema $schema): array
    {
        return [
            'client' => $schema->string()->description('Nom du client (facultatif).'),
            'client_id' => $schema->integer()->description('Numéro du client (facultatif, prioritaire sur « client »).'),
            'statut' => $schema->string()->enum(['ouverts', 'termines', 'tous'])->description('ouverts = à venir, en cours ou en pause (par défaut) ; termines ; tous.'),
            'texte' => $schema->string()->description('Mot à chercher dans le nom du projet (facultatif, sans tenir compte des accents).'),
        ];
    }

    public function handle(Request $request): Response
    {
        $client = $this->findClient($request, required: false);
        if ($client instanceof Response) {
            return $client;
        }
        $status = (string) ($request->get('statut') ?: 'ouverts');
        $needle = self::normalize((string) $request->get('texte', ''));

        $projects = Project::query()->with(['client', 'hmOrder', 'objective'])->withProgress()
            ->when($client instanceof Client, fn ($q) => $q->where('client_id', $client->id))
            ->when($status === 'ouverts', fn ($q) => $q->open())
            ->when($status === 'termines', fn ($q) => $q->where('status', ProjectStatus::Done))
            ->orderByRaw('ends_on IS NULL')->orderBy('ends_on')->orderBy('name')->get()
            ->filter(fn (Project $p) => $needle === '' || str_contains(self::normalize($p->name), $needle))->values();

        return self::json([
            'nombre' => $projects->count(),
            'projets' => $projects->map(fn (Project $p) => array_filter([
                'projet_id' => $p->id,
                'nom' => $p->name,
                'client' => $p->client->name,
                'client_id' => $p->client_id,
                'statut' => $p->status->getLabel(),
                'objectif' => $p->objective?->name,
                'debut' => self::date($p->starts_on),
                'fin_prevue' => self::date($p->ends_on),
                'fin_depassee' => $p->isLate() ?: null,
                'bon_de_commande' => $p->hmOrder?->choiceLabel(),
                'taches' => $p->tasks_count,
                'taches_terminees' => $p->done_tasks_count,
                'notes' => $p->notes_count,
                'temps_passe' => Duration::format((int) $p->time_entries_sum_minutes, '0 min'),
                'temps_prevu' => $p->tasks_sum_planned_minutes ? Duration::format((int) $p->tasks_sum_planned_minutes) : null,
                'description' => $p->description,
                'lien' => url('/projets/'.$p->id),
            ], fn ($v) => $v !== null && $v !== ''))->all(),
        ]);
    }
}
