<?php

namespace App\Http\Controllers;

use App\Models\AccessEvent;
use App\Services\Security\TemporaryAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Lien de secours du blocage hors France : ouvre l'accès à l'adresse du visiteur pendant 10 minutes. */
class TemporaryAccessController extends Controller
{
    public function __invoke(Request $request, string $token): Response
    {
        abort_unless(TemporaryAccess::valid($token), 404);

        $until = TemporaryAccess::grant((string) $request->ip());
        AccessEvent::record('bypass_used', $request, ['path' => '/acces-secours']);

        return response()->view('errors.access-temporary', [
            'ip' => $request->ip(),
            'until' => $until->setTimezone(config('app.timezone'))->format('H:i'),
            'minutes' => TemporaryAccess::MINUTES,
        ])->header('X-Robots-Tag', 'noindex')->header('Cache-Control', 'no-store');
    }
}
