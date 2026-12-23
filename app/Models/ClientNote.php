<?php

namespace App\Models;

use App\Support\NoteEditor\NoteEditorPlugin;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;

/**
 * Note d'intervention d'un client (0.7.8) : date, titre, contenu mis en forme et pièces jointes. Les fichiers sont sur
 * le disque privé DISK (jamais servis directement) : téléchargement par la route « notes.file », compte connecté.
 * Un fichier retiré d'une note, ou la note supprimée, efface le fichier du disque.
 */
class ClientNote extends Model
{
    public const DISK = 'local';

    /** Taille maximale d'une pièce jointe, en Ko (voir aussi config/livewire.php ; limites PHP réglées pour tout le compte o2switch par selectorctl, 32M / 64M). */
    public const MAX_KB = 20 * 1024;

    /** Types acceptés : PDF, Word, Excel, PowerPoint, OpenDocument, texte, CSV, images, ZIP, e-mails. */
    public const ACCEPTED = [
        'application/pdf',
        'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'application/vnd.oasis.opendocument.text', 'application/vnd.oasis.opendocument.spreadsheet',
        'application/vnd.oasis.opendocument.presentation',
        'text/plain', 'text/csv', 'application/csv',
        'image/jpeg', 'image/png', 'image/webp', 'image/gif',
        'application/zip', 'application/x-zip-compressed',
        'message/rfc822', 'application/vnd.ms-outlook',
    ];

    /**
     * Taille maximale réelle d'une pièce jointe, en Ko : MAX_KB, ramené aux limites de PHP sur ce serveur
     * (upload_max_filesize, post_max_size).
     */
    public static function uploadLimitKb(): int
    {
        $limits = [self::MAX_KB];
        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $bytes = self::iniBytes((string) ini_get($key));
            if ($bytes > 0) {
                $limits[] = intdiv($bytes, 1024);
            }
        }

        return min($limits);
    }

    private static function iniBytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;

        return match (mb_strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    protected $fillable = ['client_id', 'project_id', 'task_ids', 'occurred_on', 'title', 'body', 'attachments', 'attachment_names'];

    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'favorited_at' => 'datetime',
            'attachments' => 'array',
            'attachment_names' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Projet (0.13.0) : seulement un projet du client de la note.
        static::saving(function (ClientNote $note) {
            if ($note->project_id && $note->isDirty(['client_id', 'project_id']) && ! Project::belongsToClient($note->project_id, $note->client_id)) {
                $note->project_id = null;
            }
        });

        // Fichiers retirés de la note : effacés du disque après l'enregistrement.
        static::updated(function (ClientNote $note) {
            if ($note->wasChanged('attachments')) {
                $before = json_decode((string) $note->getRawOriginal('attachments'), true) ?: [];
                self::deleteFiles(array_diff($before, $note->attachments ?? []));
            }
            // Images retirées du texte (0.9.0).
            if ($note->wasChanged('body')) {
                self::deleteFiles(array_diff(self::imagePaths($note->getRawOriginal('body')), self::imagePaths($note->body)));
            }
        });

        static::deleted(fn (ClientNote $note) => self::deleteFiles([...($note->attachments ?? []), ...self::imagePaths($note->body)]));

        static::saved(function (ClientNote $note) {
            if ($note->pendingTaskIds !== null) {
                $note->tasks()->sync($note->pendingTaskIds);
                $note->pendingTaskIds = null;
            }
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** Projet du client (0.13.0), facultatif. */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** Tâches liées (0.8.9 : plusieurs, et une tâche peut avoir plusieurs notes). */
    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'client_note_task')->orderBy('tasks.name');
    }

    /** « task_ids » du formulaire : liens enregistrés avec la note (événement saved). */
    private ?array $pendingTaskIds = null;

    public function setTaskIdsAttribute(mixed $ids): void
    {
        $this->pendingTaskIds = array_values(array_unique(array_map('intval', array_filter((array) $ids))));
    }

    /** Notes en favori (0.10.5). */
    public function scopeFavorites(Builder $query): Builder
    {
        return $query->whereNotNull('favorited_at');
    }

    public function isFavorite(): bool
    {
        return $this->favorited_at !== null;
    }

    /**
     * Met la note en favori ou l'en retire (0.10.5). Écrit sans toucher à « modifiée le » ni déclencher les événements
     * du modèle : un favori n'est pas une modification de la note.
     */
    public function toggleFavorite(): bool
    {
        $this->favorited_at = $this->isFavorite() ? null : now();
        static::query()->whereKey($this->getKey())->toBase()->update(['favorited_at' => $this->favorited_at]);
        $this->syncOriginalAttribute('favorited_at');

        return $this->isFavorite();
    }

    public function scopeLatestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('occurred_on')->orderByDesc('id');
    }

    /** « 239,3 Ko », « 2 Mo », « 850 octets ». */
    public static function formatSize(int $bytes): string
    {
        return match (true) {
            $bytes < 1024 => $bytes.' octets',
            $bytes < 1024 ** 2 => Number::format($bytes / 1024, maxPrecision: 1, locale: 'fr').' Ko',
            default => Number::format($bytes / 1024 ** 2, maxPrecision: 1, locale: 'fr').' Mo',
        };
    }

    /** Vrai si le contenu de l'éditeur contient du texte (un éditeur vidé renvoie « <p></p> »). */
    public static function hasText(mixed $html): bool
    {
        if (is_array($html)) {
            $html = json_encode($html);
        }

        return preg_replace('/[\s\x{00A0}]+/u', '', html_entity_decode(strip_tags((string) $html))) !== '';
    }

    /**
     * Contenu nettoyé, prêt à afficher : avec les cases à cocher (0.9.0) et les images du texte, dont l'adresse
     * temporaire est refaite à chaque affichage (disque privé).
     */
    public function bodyHtml(): string
    {
        if (! self::hasText($this->body) && self::imagePaths($this->body) === []) {
            return '';
        }

        return RichContentRenderer::make($this->body)
            ->plugins([NoteEditorPlugin::make()])
            ->fileAttachmentsDisk(self::DISK)
            ->fileAttachmentsVisibility('private')
            ->toHtml();
    }

    /**
     * Images du texte (0.9.0) : chemins sur le disque privé, lus dans « data-id ».
     *
     * @return list<string>
     */
    public static function imagePaths(mixed $html): array
    {
        if (is_array($html)) {
            $html = json_encode($html);
        }
        preg_match_all('/data-id=(?:"|\\\\")(notes\/[^"\\\\]+)/', (string) $html, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * Pièces jointes présentes sur le disque.
     *
     * @return list<array{index: int, name: string, extension: string, size: string, url: string}>
     */
    public function files(): array
    {
        $disk = Storage::disk(self::DISK);
        $files = [];

        foreach (array_values($this->attachments ?? []) as $index => $path) {
            if (! $disk->exists($path)) {
                continue;
            }
            $name = $this->fileName($path);
            $files[] = [
                'index' => $index,
                'name' => $name,
                'extension' => mb_strtoupper(pathinfo($name, PATHINFO_EXTENSION)),
                'size' => self::formatSize($disk->size($path)),
                'url' => route('notes.file', ['note' => $this, 'index' => $index]),
            ];
        }

        return $files;
    }

    public function fileName(string $path): string
    {
        return ($this->attachment_names ?? [])[$path] ?? basename($path);
    }

    /** @param  iterable<string>  $paths */
    private static function deleteFiles(iterable $paths): void
    {
        foreach ($paths as $path) {
            if (is_string($path) && $path !== '') {
                Storage::disk(self::DISK)->delete($path);
            }
        }
    }
}
