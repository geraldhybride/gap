<?php

namespace App\Support;

use App\Enums\RequestStatus;
use App\Models\FeatureRequest;

/**
 * Livraison des demandes par le journal (0.8.11) : « demande n° 12 » (ou « demandes n° 12 et 14 », « demande 12 »
 * avec n°/no/#) écrit dans la section d'une version de CHANGELOG.md marque la demande livrée dans cette version.
 * Une demande déjà livrée ou refusée n'est pas touchée. Appelé par demandes:livrer (planifiée, et au déploiement).
 * Ne citer ainsi une demande QUE dans la version qui la livre.
 */
final class ChangelogDeliveries
{
    public const PATTERN = '/\bdemandes?\s+(?:n°|n\s?o\.?|#)\s*(\d+(?:\s*(?:,|et)\s*(?:n°\s*)?\d+)*)/iu';

    private const HEADING = '/^##\s+(\d+\.\d+\.\d+)\b[^\n]*$/m';

    /**
     * Numéros de demande cités par chaque version, de la plus ancienne à la plus récente.
     *
     * @return array<int, string> numéro de demande => version qui la livre (la première qui la cite)
     */
    public static function mentions(string $markdown): array
    {
        preg_match_all(self::HEADING, $markdown, $headings, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $found = [];
        foreach ($headings as $i => $h) {
            $start = $h[0][1] + strlen($h[0][0]);
            $end = isset($headings[$i + 1]) ? $headings[$i + 1][0][1] : strlen($markdown);
            preg_match_all(self::PATTERN, substr($markdown, $start, $end - $start), $m);
            foreach ($m[1] as $list) {
                preg_match_all('/\d+/', $list, $ids);
                foreach ($ids[0] as $id) {
                    $found[(int) $id][] = $h[1][0];
                }
            }
        }

        // Le journal va du plus récent au plus ancien : la version qui livre est la plus ancienne qui cite.
        return array_map(fn (array $versions) => end($versions), $found);
    }

    /**
     * Marque livrées les demandes citées.
     *
     * @return list<FeatureRequest> demandes passées à Livrée
     */
    public static function deliver(?string $markdown = null): array
    {
        $markdown ??= is_readable($path = base_path('CHANGELOG.md')) ? (string) file_get_contents($path) : '';
        $mentions = self::mentions($markdown);
        if ($mentions === []) {
            return [];
        }

        $delivered = [];
        FeatureRequest::query()->whereKey(array_keys($mentions))->open()->get()
            ->each(function (FeatureRequest $request) use ($mentions, &$delivered): void {
                $request->update(['status' => RequestStatus::Delivered, 'delivered_version' => $mentions[$request->id]]);
                $delivered[] = $request;
            });

        return $delivered;
    }
}
