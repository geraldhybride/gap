<?php

namespace App\Filament\Pages;

use App\Models\FeatureRequest;
use App\Support\AppVersion;
use App\Support\ChangelogDeliveries;
use App\Support\ChangelogStats;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;

/** Nouveautés : CHANGELOG.md (racine du projet) mis en page ; ancre par version, demandes citées en lien (0.8.11). */
class Changelog extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static ?string $navigationLabel = 'Nouveautés';

    protected static ?string $title = 'Nouveautés';

    protected static ?string $slug = 'nouveautes';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.changelog';

    public function getSubheading(): string|Htmlable|null
    {
        $date = AppVersion::date();

        return 'Version installée : '.AppVersion::number().($date ? ' du '.$date : '');
    }

    protected function getViewData(): array
    {
        $path = base_path('CHANGELOG.md');
        $markdown = is_readable($path) ? (string) file_get_contents($path) : '';

        // Le premier titre (« # Journal des modifications ») fait doublon avec le titre de la page.
        $markdown = (string) preg_replace('/\A\s*#\s[^\n]*\n/', '', $markdown);

        $html = Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        return [
            'stats' => ChangelogStats::summary($markdown),
            'html' => self::linkRequests(self::anchorVersions($html)),
        ];
    }

    /** Ancre sur chaque version (« #v0-8-11 »), pour les liens des demandes livrées (0.8.11). */
    public static function anchorVersions(string $html): string
    {
        return (string) preg_replace_callback('/<h2>(\d+\.\d+\.\d+)\b/u',
            fn (array $m) => '<h2 id="'.FeatureRequest::versionAnchor($m[1]).'">'.$m[1], $html);
    }

    /** « demande n° 12 » (ou « demandes n° 12 et 14 ») mène à la demande, si elle existe encore (0.8.11). */
    public static function linkRequests(string $html): string
    {
        return (string) preg_replace_callback(ChangelogDeliveries::PATTERN, function (array $m) {
            $linked = preg_replace_callback('/\d+/', function (array $id) {
                $request = FeatureRequest::find((int) $id[0]);

                return $request ? '<a href="'.e($request->url()).'" title="'.e($request->title).'">'.$id[0].'</a>' : $id[0];
            }, $m[1]);

            return str_replace($m[1], $linked, $m[0]);
        }, $html);
    }
}
