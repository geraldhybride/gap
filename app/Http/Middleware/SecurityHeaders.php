<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité (0.21.1), middleware global, le plus à l'extérieur : aussi sur les refus hors de France.
 *
 * La politique de contenu limite les IMAGES à GAP et à la photo du compte Google : une image distante glissée dans un
 * compte rendu ou une note ne peut pas faire sortir de données. Pas de script-src (Livewire et Alpine en ont besoin en
 * ligne) ni de form-action (l'accord OAuth renvoie vers claude.ai).
 */
class SecurityHeaders
{
    public const POLICY = "img-src 'self' data: blob: https://*.googleusercontent.com https://ui-avatars.com; "
        ."frame-ancestors 'self'; base-uri 'self'; object-src 'none'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'Content-Security-Policy' => self::POLICY,
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];
        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }
        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
