<?php

namespace App\Mcp\Tools;

use App\Models\Client;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Lister les clients')]
#[Description('Clients de GAP (dont les clients internes HC et Nematis), avec leur numéro (client_id), le nombre de tâches ouvertes et le lien vers Hybride Manager quand ils y sont reliés. Filtre facultatif sur le nom.')]
#[IsReadOnly]
#[IsIdempotent]
class ListerClientsTool extends GapTool
{
    protected string $name = 'lister_clients';

    public function schema(JsonSchema $schema): array
    {
        return [
            'texte' => $schema->string()->description('Partie du nom du client (facultatif, sans tenir compte des accents).'),
            'avec_taches' => $schema->boolean()->description('Vrai = seulement les clients qui ont des tâches ouvertes.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $needle = self::normalize((string) $request->get('texte', ''));
        $clients = Client::query()->ordered()->withCount('openTasks')->with('hmClient')->get()
            ->filter(fn (Client $c) => $needle === '' || str_contains(self::normalize($c->name), $needle))
            ->filter(fn (Client $c) => ! $request->get('avec_taches') || $c->open_tasks_count > 0)
            ->values();

        return self::json([
            'nombre' => $clients->count(),
            'clients' => $clients->map(fn (Client $c) => array_filter([
                'client_id' => $c->id,
                'nom' => $c->name,
                'interne' => $c->is_internal ?: null,
                'taches_ouvertes' => $c->open_tasks_count,
                'hybride_manager' => $c->hmUrl(),
                'lien' => self::clientUrl($c),
            ], fn ($v) => $v !== null))->all(),
        ]);
    }
}
