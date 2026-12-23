<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Lien ou document d'un projet (0.14.0) : « url » (http ou https) OU « path », fichier sur le disque privé
 * ClientNote::DISK, servi par la route « projects.file ». Document supprimé = fichier effacé ; pour que ce soit vrai
 * aussi quand le projet ou le client disparaît, Project et Client suppriment un par un (la base n'émet pas d'événement).
 */
class ProjectDocument extends Model
{
    protected $fillable = ['name', 'url', 'path'];

    protected static function booted(): void
    {
        static::deleted(function (ProjectDocument $document) {
            if ($document->path) {
                Storage::disk(ClientNote::DISK)->delete($document->path);
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function isLink(): bool
    {
        return $this->url !== null;
    }

    public function href(): string
    {
        return $this->url ?? route('projects.file', ['document' => $this]);
    }

    /** « PDF », « JPG » (fichiers). */
    public function extension(): string
    {
        return mb_strtoupper(pathinfo((string) $this->path, PATHINFO_EXTENSION));
    }

    public function isImage(): bool
    {
        return in_array($this->extension(), ['JPG', 'JPEG', 'PNG', 'WEBP', 'GIF'], true);
    }

    /** Sous le nom : le site d'un lien, ou la taille d'un fichier. */
    public function detail(): string
    {
        if ($this->isLink()) {
            return (string) parse_url($this->url, PHP_URL_HOST);
        }
        $disk = Storage::disk(ClientNote::DISK);

        return $disk->exists($this->path) ? ClientNote::formatSize($disk->size($this->path)) : 'Fichier introuvable';
    }

    /** « www.exemple.fr » → « https://www.exemple.fr » ; null si l'adresse n'est pas une adresse web (http ou https). */
    public static function normalizeUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url !== '' && ! preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
            $url = 'https://'.$url;
        }
        $valid = filter_var($url, FILTER_VALIDATE_URL) || filter_var(self::asciiUrl($url), FILTER_VALIDATE_URL);

        return $valid && preg_match('#^https?://[^/]+\.[^/]+#i', $url) ? $url : null;
    }

    /** Accents et espaces encodés, pour la vérification seulement. */
    private static function asciiUrl(string $url): string
    {
        return (string) preg_replace_callback('/[^\x21-\x7E]/u', fn (array $m) => rawurlencode($m[0]), $url);
    }
}
