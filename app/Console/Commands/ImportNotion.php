<?php

namespace App\Console\Commands;

use App\Services\Notion\NotionImport;
use Illuminate\Console\Command;
use Throwable;

/**
 * Reprise unique des tâches de Notion, en trois temps (voir App\Services\Notion\NotionImport) :
 *   gap:import-notion fichier --proposer             tableau des correspondances de clients (fichier écrit à côté)
 *   gap:import-notion fichier --limite=10            essai : tâches telles qu'elles seront créées, rien d'écrit
 *   gap:import-notion fichier --confirmer            import complet (tâches déjà reprises sautées)
 */
class ImportNotion extends Command
{
    protected $signature = 'gap:import-notion {fichier : export JSON des tâches Notion}
        {--proposer : écrire le tableau des correspondances de clients}
        {--correspondances= : fichier des correspondances (par défaut : correspondances.json à côté du fichier)}
        {--limite= : nombre de tâches à montrer ou à importer}
        {--confirmer : écrire dans la base}';

    protected $description = 'Reprise des tâches de Notion (correspondances, essai, import)';

    public function handle(NotionImport $import): int
    {
        try {
            $rows = NotionImport::load($this->argument('fichier'));
            $mappingPath = $this->option('correspondances') ?: dirname($this->argument('fichier')).'/correspondances.json';

            if ($this->option('proposer')) {
                $mapping = $import->propose($rows);
                file_put_contents($mappingPath, json_encode($mapping, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                $this->table(['Client Notion', 'Tâches', 'Choix', 'Client retenu', 'Confiance', 'Autre possibilité'],
                    collect($mapping)->map(fn ($m, $name) => [
                        $name, $m['taches'], $m['choix'],
                        match ($m['choix']) {
                            'hm' => $m['hm_nom'].' (n° '.$m['hm_id'].')', 'interne' => $m['client'], 'nouveau' => $m['nom'], default => '—'
                        },
                        $m['confiance'] ?? '', $m['autre'] ?? '',
                    ])->values()->all());
                $this->info(count($mapping).' clients Notion ; correspondances écrites dans '.$mappingPath);

                return self::SUCCESS;
            }

            if (! is_file($mappingPath)) {
                $this->error('Correspondances absentes : lancer d\'abord --proposer, puis les faire valider.');

                return self::FAILURE;
            }
            $mapping = json_decode((string) file_get_contents($mappingPath), true) ?: [];
            $plan = $import->plan($rows, $mapping);
            if ($limit = (int) $this->option('limite')) {
                $plan = array_slice($plan, 0, $limit);
            }

            if (! $this->option('confirmer')) {
                $this->table(['Créée le', 'Tâche', 'Client', 'État', 'Suivi', 'Échéance', 'Type', 'Action', 'LD'],
                    array_map(fn ($t) => [
                        $t['created_at']->timezone(config('app.timezone'))->format('d/m/Y'),
                        mb_strimwidth($t['name'], 0, 60, '…'),
                        match ($t['target']['choix'] ?? null) {
                            'hm' => $t['target']['hm_nom'], 'interne' => $t['target']['client'], 'nouveau' => $t['target']['nom'].' (nouveau)', default => '—'
                        },
                        $t['state']->getLabel(), $t['track']->getLabel(), $t['due_on'] ?? '', $t['type'] ?? '', $t['action'] ?? '', $t['notion_lead_time'] ?? '',
                    ], $plan));
                $this->info(count($plan).' tâche(s) à créer. Essai seulement : rien n\'est écrit (ajouter --confirmer).');

                return self::SUCCESS;
            }

            [$tasks, $clients] = $import->import($plan);
            $this->info("{$tasks} tâche(s) créée(s), {$clients} client(s) créé(s).");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
