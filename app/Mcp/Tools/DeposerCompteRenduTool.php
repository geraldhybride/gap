<?php

namespace App\Mcp\Tools;

use App\Models\Agent;
use App\Models\AgentReport;
use App\Models\AgentRun;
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
            'lancement_id' => $schema->integer()->description('Numéro du lancement donné par GAP dans le texte de la tâche planifiée (« lancement_id = … »), à recopier tel quel.'),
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

        [$registered, $run] = $this->origin($request, $agent);
        if ($run instanceof Response) {
            return $run;
        }

        $report = AgentReport::create([
            'agent' => mb_substr($agent, 0, 180),
            'agent_id' => $registered?->id,
            'agent_run_id' => $run?->id,
            'title' => mb_substr($title, 0, 300),
            'body' => $body,
            'client_id' => $client instanceof Client ? $client->id : ($task instanceof Task ? $task->client_id : null),
            'task_id' => $task instanceof Task ? $task->id : null,
        ]);

        $this->record($request, 'report_filed', $report, 'Compte rendu : '.$report->title, ['titre' => $report->title, 'caracteres' => mb_strlen($body), 'lancement_id' => $run?->id]);

        return self::json(['resultat' => 'Compte rendu déposé dans GAP.', 'compte_rendu_id' => $report->id, 'lancement_id' => $run?->id, 'lien' => url('/agents/comptes-rendus')]);
    }

    /**
     * Agent du registre et lancement d'origine (0.6.0) : lancement_id donné par GAP dans le texte du lancement ;
     * sinon l'agent du registre de même nom et son dernier lancement réussi des dernières 24 h sans compte rendu.
     *
     * @return array{0: ?Agent, 1: AgentRun|Response|null}
     */
    private function origin(Request $request, string $name): array
    {
        if ($request->get('lancement_id') !== null) {
            $run = AgentRun::query()->find((int) $request->get('lancement_id'));

            return $run ? [$run->agent, $run] : [null, Response::error('Lancement introuvable : recopier le lancement_id donné par GAP, ou ne pas le donner.')];
        }

        $agent = Agent::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
        $run = $agent?->runs()->where('status', 'launched')->where('created_at', '>=', now()->subDay())
            ->whereDoesntHave('reports')->latest('id')->first();

        return [$agent, $run];
    }
}
