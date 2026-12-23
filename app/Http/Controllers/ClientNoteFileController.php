<?php

namespace App\Http\Controllers;

use App\Models\ClientNote;
use App\Support\PrivateFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pièce jointe d'une note client (0.7.8), compte connecté seulement (route « notes.file ») : voir PrivateFile. */
class ClientNoteFileController extends Controller
{
    public function __invoke(ClientNote $note, int $index): StreamedResponse
    {
        return PrivateFile::response(array_values($note->attachments ?? [])[$index] ?? null, $note->fileName(...));
    }
}
