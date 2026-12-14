<?php

namespace App\Filament\Pages;

use App\Support\AppVersion;
use App\Support\ChangelogStats;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;

/** Nouveautés : CHANGELOG.md (racine du projet) mis en page. */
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

        return [
            'stats' => ChangelogStats::summary($markdown),
            'html' => Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]),
        ];
    }
}
