<?php

namespace App\Http\Middleware;

use App\Models\AppSetting;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Client;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Connecteur Claude (0.5.0), après « auth:api » : compte autorisé pour le connecteur (User::canUseConnector()) et jeton de portée « mcp:use », vérifiés à
 * chaque appel. Note le dernier appel (AppSetting « mcp.last_call » : date, outil, client OAuth), lu par Réglages ›
 * Connexions. Les écritures sont, elles, inscrites au journal par chaque outil (GapTool::record()).
 */
class EnsureClaudeAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        if (! $user instanceof User || ! $user->canUseConnector()) {
            return self::refused('Compte non autorisé dans GAP.');
        }

        // L'extension Chrome ne sert qu'aux chronos, même avec un jeton qui demanderait la portée de Claude.
        if ($token === null || ! $token->can(Registrar::OAUTH_SCOPE) || $token->oauth_client_id === config('gap.extension.client_id')) {
            return self::refused('Jeton non prévu pour le connecteur Claude.');
        }

        $message = json_decode($request->getContent(), true);
        $tool = is_array($message) && ($message['method'] ?? null) === 'tools/call' ? (string) ($message['params']['name'] ?? '') : null;

        if ($tool !== null) {
            try {
                $client = Client::query()->whereKey($token->oauth_client_id)->value('name');
                $request->attributes->set('gap.oauth_client', $client);
                AppSetting::put('mcp.last_call', ['at' => now()->toIso8601String(), 'tool' => $tool, 'client' => $client]);
            } catch (Throwable $e) {
                report($e); // le suivi ne doit jamais empêcher la réponse
            }
        }

        return $next($request);
    }

    private static function refused(string $message): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32001, 'message' => $message]], 403);
    }
}
