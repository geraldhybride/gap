<?php

namespace App\Mcp\Tools;

use App\Enums\ObjectiveStatus;
use App\Models\Objective;
use App\Models\Project;
use App\Support\Duration;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Lister les objectifs')]
#[Description('Objectifs de Gérald dans GAP (un cap qui regroupe des projets et des tâches de plusieurs clients), avec leur numéro (objectif_id), leur résultat attendu, leur statut, leur avancement, le temps passé et leurs projets. Les tâches d\'un objectif : « lister_taches » avec objectif_id.')]
#[IsReadOnly]
#[IsIdempotent]
class ListerObjectifsTool extends GapTool
{
    protected string $name = 'lister_objectifs';

    public function schema(JsonSchema $schema): array
    {
        return [
            'statut' => $schema->string()->enum(['ouverts', 'atteints', 'tous'])->description('ouverts = à venir, en cours ou en pause (par défaut) ; atteints ; tous.'),
            'texte' => $schema->string()->description('Mot à chercher dans le nom de l\'objectif (facultatif, sans tenir compte des accents).'),
        ];
    }

    public function handle(Request $request): Response
    {
        $status = (string) ($request->get('statut') ?: 'ouverts');
        $needle = self::normalize((string) $request->get('texte', ''));

        $objectives = Objective::query()->with('projects.client')
            ->when($status === 'ouverts', fn ($q) => $q->open())
            ->when($status === 'atteints', fn ($q) => $q->where('status', ObjectiveStatus::Achieved))
            ->orderByRaw('target_on IS NULL')->orderBy('target_on')->orderBy('name')->get()
            ->filter(fn (Objective $o) => $needle === '' || str_contains(self::normalize($o->name), $needle))->values();

        return self::json([
            'nombre' => $objectives->count(),
            'objectifs' => $objectives->map(fn (Objective $o) => array_filter([
                'objectif_id' => $o->id,
                'nom' => $o->name,
                'resultat_attendu' => $o->outcome,
                'statut' => $o->status->getLabel(),
                'date_visee' => self::date($o->target_on),
                'date_visee_depassee' => $o->isLate() ?: null,
                'taches' => $o->figures()['total'],
                'taches_terminees' => $o->figures()['done'],
                'temps_passe' => Duration::format($o->figures()['spent'], '0 min'),
                'temps_prevu' => $o->figures()['planned'] ? Duration::format($o->figures()['planned']) : null,
                'temps_cette_semaine' => Duration::format($o->weekMinutes(), '0 min'),
                'derniere_activite' => self::date($o->lastActivity()),
                'projets' => $o->projects->map(fn (Project $p) => ['projet_id' => $p->id, 'nom' => $p->name, 'client' => $p->client->name])->all() ?: null,
                'description' => $o->description,
                'lien' => url('/objectifs/'.$o->id),
            ], fn ($v) => $v !== null && $v !== ''))->all(),
        ]);
    }
}
