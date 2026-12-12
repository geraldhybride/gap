<?php

namespace App\Services\Hm;

use App\Models\HmClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Relit la liste des clients de Hybride Manager (GET {HM}/api/gap/clients, clé Bearer) et met à jour la copie
 * hm_clients. Un client absent de la réponse n'est jamais supprimé : missing_since (il peut être relié à un client
 * de GAP). Une réponse vide ou réduite de plus de moitié est refusée (garde-fou contre une panne de HM).
 */
class HmSyncer
{
    /** @return array{read: int, created: int, updated: int, missing: int} */
    public function sync(): array
    {
        try {
            $clients = $this->fetch();
            $known = HmClient::query()->whereNull('missing_since')->count();
            if ($known > 10 && count($clients) < $known / 2) {
                throw new RuntimeException('Réponse suspecte de Hybride Manager : '.count($clients).' clients au lieu d\'environ '.$known.'. Rien n\'a été changé.');
            }

            $result = DB::transaction(fn () => $this->store($clients));
        } catch (Throwable $e) {
            HmSettings::recordSync(false, $e->getMessage());
            throw $e;
        }

        HmSettings::recordSync(true, $result['read'].' clients lus, '.$result['created'].' nouveaux, '.$result['missing'].' absents de HM.');

        return $result;
    }

    /** @return list<array<string, mixed>> */
    public function fetch(): array
    {
        $key = HmSettings::apiKey() ?? throw new RuntimeException('Clé de l\'API de Hybride Manager absente (Réglages › Connexions).');

        $response = Http::withToken($key)->acceptJson()->timeout(30)
            ->withHeaders(['User-Agent' => 'GAP/1.0'])
            ->get(HmSettings::url().'/api/gap/clients');

        if ($response->status() === 401) {
            throw new RuntimeException('Hybride Manager refuse la clé de l\'API (à recréer : php artisan gap:cle-api).');
        }
        if (! $response->successful() || ! is_array($response->json('clients'))) {
            throw new RuntimeException('Hybride Manager ne répond pas correctement (code '.$response->status().').');
        }

        return $response->json('clients');
    }

    /** @param  list<array<string, mixed>>  $clients */
    private function store(array $clients): array
    {
        $created = $updated = 0;
        $seen = [];

        foreach ($clients as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0 || blank($row['nom'] ?? null)) {
                continue;
            }
            $seen[] = $id;

            $client = HmClient::query()->findOrNew($id);
            $client->forceFill([
                'id' => $id,
                'name' => (string) $row['nom'],
                'frontiva_id' => $row['frontiva_id'] ?? null,
                'url' => $row['lien'] ?? null,
                'sites' => array_values(array_map(fn ($s) => [
                    'id' => $s['id'] ?? null, 'nom' => $s['nom'] ?? null, 'adresse' => $s['adresse'] ?? null, 'statut' => $s['statut'] ?? null,
                ], (array) ($row['sites'] ?? []))),
                'missing_since' => null,
            ]);
            $client->exists ? ($client->isDirty() && $updated++) : $created++;
            $client->save();
        }

        $missing = HmClient::query()->whereNotIn('id', $seen ?: [0])->whereNull('missing_since')->update(['missing_since' => now()]);

        return ['read' => count($seen), 'created' => $created, 'updated' => $updated, 'missing' => $missing];
    }
}
