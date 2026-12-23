<?php

namespace App\Http\Controllers;

use App\Models\ProjectDocument;
use App\Support\PrivateFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Document d'un projet (0.14.0), compte connecté seulement (route « projects.file ») : voir PrivateFile. */
class ProjectFileController extends Controller
{
    public function __invoke(ProjectDocument $document): StreamedResponse
    {
        return PrivateFile::response($document->path, function () use ($document): string {
            // Document renommé sans son extension : elle est remise, pour qu'il s'ouvre avec le bon logiciel.
            $extension = pathinfo((string) $document->path, PATHINFO_EXTENSION);
            $name = str_replace(['/', '\\'], '-', $document->name);

            return $extension === '' || str_ends_with(mb_strtolower($name), '.'.mb_strtolower($extension)) ? $name : $name.'.'.$extension;
        });
    }
}
