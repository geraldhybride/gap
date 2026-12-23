<?php

namespace App\Support;

use App\Models\ClientNote;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fichier du disque privé (notes 0.7.8, projets 0.14.0) envoyé au compte connecté : PDF, images et texte s'ouvrent dans
 * le navigateur, le reste se télécharge ; toujours sous son nom d'origine.
 */
final class PrivateFile
{
    private const INLINE = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'text/plain'];

    public static function response(?string $path, callable $name): StreamedResponse
    {
        abort_unless(auth()->user()?->isAllowed(), 403);

        $disk = Storage::disk(ClientNote::DISK);
        abort_if($path === null || ! $disk->exists($path), 404);

        $mime = $disk->mimeType($path) ?: 'application/octet-stream';
        $headers = ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];

        return in_array($mime, self::INLINE, true)
            ? $disk->response($path, $name($path), $headers)
            : $disk->download($path, $name($path), $headers);
    }
}
