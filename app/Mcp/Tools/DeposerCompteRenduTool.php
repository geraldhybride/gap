<?php

namespace App\Mcp\Tools;

use App\Models\AgentReport;
use App\Models\Client;
use App\Models\Task;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;

#[Title('Déposer un compte rendu')]
#[Description('Dépose dans GAP le compte rendu d\'un agent (tâche planifiée de claude.ai) ou d\'un travail de Claude : titre et texte (Markdown), rattachés si besoin à un client ou à une tâche. Gérald le lit dans GAP, rubrique Agents.')]
class DeposerCompteRenduTool extends GapTool
{
    protected string $name = 'deposer_compte_rendu';

    public function schema(JsonSchema $schema): array
    {
        return [
            'agent' => $schema->string()->description('Nom de l\'agent ou de la tâche planifiée (ex. « Veille concurrence »).')->required(),
            'titre' => $schema->string()->description('Titre court du compte rendu.')->required(),
            'contenu' => $schema->string()->description('Texte du compte rendu, en Markdown (100 000 caractères au plus).')->required(),
            'client' => $schema->string()->description('Nom du client concerné (facultatif).'),
            'client_id' => $schema->integer()->description('Numéro du client concerné (facultatif).'),
            'tache_id' => $schema->integer()->description('Numéro de la tâche concernée (facultatif).'),
        ];
    }

    public function handle(Request $request): Response
    {
        $agent = trim((string) $request->get('agent', ''));
        $title = trim((string) $request->get('titre', ''));
        $body = trim((string) $request->get('contenu', ''));
        if ($agent === '' || $title === '' || $body === '') {
            return Response::error('Indiquez « agent », « titre » et « contenu ».');
        }
        if (mb_strlen($body) > 100_000) {
            return Response::error('Compte rendu trop long (100 000 caractères au plus).');
        }

        $client = $this->findClient($request, required: false);
        if ($client instanceof Response) {
            return $client;
        }
        $task = null;
        if ($request->get('tache_id') !== null) {
            $task = $this->findTask($request);
            if ($task instanceof Response) {
                return $task;
            }
        }

        $report = AgentReport::create([
            'agent' => mb_substr($agent, 0, 180),
            'title' => mb_substr($title, 0, 300),
            'body' => $body,
            'client_id' => $client instanceof Client ? $client->id : ($task instanceof Task ? $task->client_id : null),
            'task_id' => $task instanceof Task ? $task->id : null,
        ]);

        $this->record($request, 'report_filed', $report, 'Compte rendu : '.$report->title, ['titre' => $report->title, 'caracteres' => mb_strlen($body)]);

        return self::json(['resultat' => 'Compte rendu déposé dans GAP.', 'compte_rendu_id' => $report->id, 'lien' => url('/agents/comptes-rendus')]);
    }
}
