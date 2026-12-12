<?php

namespace App\Support;

/**
 * Version de l'application, lue dans le fichier VERSION à la racine
 * (format : « GAP 0.1.0 (12 décembre 2026) »).
 *
 * À chaque version : mettre à jour VERSION et ajouter une entrée en tête de CHANGELOG.md.
 */
final class AppVersion
{
    /** @var array{number: string, date: ?string}|null */
    private static ?array $parsed = null;

    public static function number(): string
    {
        return self::parse()['number'];
    }

    public static function date(): ?string
    {
        return self::parse()['date'];
    }

    /** @return array{number: string, date: ?string} */
    private static function parse(): array
    {
        if (self::$parsed !== null) {
            return self::$parsed;
        }

        $path = base_path('VERSION');
        $line = is_readable($path) ? trim((string) file_get_contents($path)) : '';

        preg_match('/(\d+\.\d+\.\d+)(?:\s*\(([^)]+)\))?/', $line, $matches);

        return self::$parsed = [
            'number' => $matches[1] ?? 'inconnue',
            'date' => $matches[2] ?? null,
        ];
    }
}
