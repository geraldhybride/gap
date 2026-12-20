<?php

namespace App\Mcp\Tools;

use App\Models\FeatureRequest;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('Créer une demande')]
#[Description('Dépose une demande de fonctionnalité pour GAP lui-même (idée d\'évolution de l\'application, pas une tâche client), au statut « Demande ». Vérifier d\'abord avec « lister_demandes » qu\'elle n\'existe pas déjà. L\'écriture est notée au journal de GAP avec l\'agent.')]
class CreerDemandeTool extends GapTool
{
    protected string $name = 'creer_demande';

    public function schema(JsonSchema $schema): array
    {
        return [
            'titre' => $schema->string()->description('L\'idée en quelques mots.')->required(),
            'details' => $schema->string()->description('Le besoin, un exemple, l\'écran concerné (facultatif).'),
            'rubrique' => $schema->string()->enum(array_keys(FeatureRequest::sections()))
                ->description('Rubrique de GAP : '.collect(FeatureRequest::sections())->map(fn ($label, $key) => $key.' = '.$label)->join(', ').' (general par défaut).'),
            'priorite' => $schema->string()->enum(['haute', 'normale', 'basse'])->description('Priorité proposée (facultatif ; Gérald la fixe sinon).'),
            'agent' => $schema->string()->description('Nom de l\'agent qui écrit (tâche planifiée) ; sinon le nom de l\'application Claude.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $title = trim((string) $request->get('titre', ''));
        if ($title === '') {
            return Response::error('Indiquez l\'idée (« titre »).');
        }

        $section = (string) ($request->get('rubrique') ?: 'general');
        if (! array_key_exists($section, FeatureRequest::sections())) {
            return Response::error('Rubrique inconnue : « '.$section.' ».');
        }

        $priority = $request->get('priorite');
        $priorityId = $priority ? array_search(Str::ucfirst(mb_strtolower((string) $priority)), FeatureRequest::PRIORITIES, true) : null;
        if ($priority && $priorityId === false) {
            return Response::error('Priorité inconnue : « '.$priority.' » (haute, normale ou basse).');
        }

        $featureRequest = FeatureRequest::create([
            'title' => Str::limit($title, 250, ''),
            'description' => trim((string) $request->get('details', '')) ?: null,
            'section' => $section,
            'priority' => $priorityId ?: null,
            'author' => $this->agent($request),
            'source' => 'claude',
        ]);

        $this->record($request, 'request_created', $featureRequest, 'Demande déposée : '.$featureRequest->title,
            array_filter(['titre' => $title, 'rubrique' => $section, 'priorite' => $priority]));

        return self::json(['resultat' => 'Demande n° '.$featureRequest->id.' déposée.'] + ListerDemandesTool::request($featureRequest));
    }
}
