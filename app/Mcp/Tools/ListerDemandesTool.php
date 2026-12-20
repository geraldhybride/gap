<?php

namespace App\Mcp\Tools;

use App\Enums\RequestStatus;
use App\Models\FeatureRequest;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Lister les demandes')]
#[Description('Demandes de fonctionnalités pour GAP lui-même (idées d\'évolution), avec leur numéro, statut, rubrique, priorité et version. Par défaut les demandes ouvertes (Demande, Acceptée, En cours). À consulter avant « creer_demande » pour éviter un doublon.')]
#[IsReadOnly]
#[IsIdempotent]
class ListerDemandesTool extends GapTool
{
    protected string $name = 'lister_demandes';

    public function schema(JsonSchema $schema): array
    {
        return [
            'statut' => $schema->string()->enum(['ouvertes', 'toutes', ...array_map(fn (RequestStatus $s) => $s->value, RequestStatus::cases())])
                ->description('ouvertes (par défaut), toutes, ou un statut : '.collect(RequestStatus::cases())->map(fn (RequestStatus $s) => $s->value.' = '.$s->getLabel())->join(', ').'.'),
            'texte' => $schema->string()->description('Mot à chercher dans le titre et les détails (facultatif, sans tenir compte des accents).'),
        ];
    }

    public function handle(Request $request): Response
    {
        $status = (string) ($request->get('statut') ?: 'ouvertes');
        $query = FeatureRequest::query()->ordered();
        if ($status === 'ouvertes') {
            $query->open();
        } elseif ($status !== 'toutes') {
            if (! RequestStatus::tryFrom($status)) {
                return Response::error('Statut inconnu : « '.$status.' ».');
            }
            $query->where('status', $status);
        }

        $needle = self::normalize((string) $request->get('texte', ''));
        $requests = $query->get()
            ->filter(fn (FeatureRequest $r) => $needle === '' || str_contains(self::normalize($r->title.' '.$r->description), $needle))
            ->values();

        return self::json([
            'nombre' => $requests->count(),
            'demandes' => $requests->map(fn (FeatureRequest $r) => self::request($r))->all(),
        ]);
    }

    public static function request(FeatureRequest $r): array
    {
        return array_filter([
            'demande_id' => $r->id,
            'titre' => $r->title,
            'details' => $r->description,
            'statut' => $r->status->getLabel(),
            'rubrique' => $r->sectionLabel(),
            'priorite' => $r->priorityLabel(),
            'version_prevue' => $r->status->isOpen() ? $r->target_version : null,
            'version_livree' => $r->delivered_version,
            'motif_refus' => $r->rejection_reason,
            'deposee_le' => self::date($r->created_at),
            'deposee_par' => $r->author,
            'lien' => $r->url(),
        ], fn ($v) => $v !== null && $v !== '');
    }
}
