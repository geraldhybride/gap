<?php

namespace App\Http\Controllers;

use App\Models\ClientNote;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Téléchargement d'une pièce jointe de note client (0.7.8), compte connecté seulement (route « notes.file »). Les PDF
 * et les images s'ouvrent dans le navigateur, les autres fichiers se téléchargent ; toujours sous leur nom d'origine.
 */
class ClientNoteFileController extends Controller
{
    private const INLINE = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'text/plain'];

    public function __invoke(ClientNote $note, int $index): StreamedResponse
    {
        abort_unless(auth()->user()?->isAllowed(), 403);

        $path = array_values($note->attachments ?? [])[$index] ?? null;
        $disk = Storage::disk(ClientNote::DISK);
        abort_if($path === null || ! $disk->exists($path), 404);

        $mime = $disk->mimeType($path) ?: 'application/octet-stream';
        $headers = ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];

        return in_array($mime, self::INLINE, true)
            ? $disk->response($path, $note->fileName($path), $headers)
            : $disk->download($path, $note->fileName($path), $headers);
    }
}
