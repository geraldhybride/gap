<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Extension Chrome des chronos (0.8.1) : le dossier extension/ du projet, en .zip, pour l'installer depuis n'importe
 * quel poste (Réglages › Connexions › « Télécharger l'extension »). Archive faite à la demande, dossier « gap-chronos »,
 * effacée après l'envoi. Compte qui ouvre GAP seulement.
 */
class ExtensionDownloadController
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        abort_unless($request->user() instanceof User && $request->user()->isAllowed(), 403);

        $source = base_path('extension');
        $version = json_decode((string) File::get($source.'/manifest.json'), true)['version'] ?? 'x';
        $path = tempnam(sys_get_temp_dir(), 'gap-ext');

        $zip = new ZipArchive;
        abort_unless($zip->open($path, ZipArchive::OVERWRITE) === true, 500, 'Archive impossible à créer.');
        foreach (File::allFiles($source) as $file) {
            $zip->addFile($file->getPathname(), 'gap-chronos/'.str_replace('\\', '/', $file->getRelativePathname()));
        }
        $zip->close();

        return response()->download($path, 'gap-chronos-'.$version.'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }
}
