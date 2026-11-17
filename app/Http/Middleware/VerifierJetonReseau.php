<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifierJetonReseau
{
    public function handle(Request $request, Closure $next): Response
    {
        $attendu = (string) config('babel.network_token', '');
        $recu = $request->bearerToken();

        if ($attendu === '' || $recu === null || ! hash_equals($attendu, $recu)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_NETWORK_TOKEN',
                    'champ' => null,
                    'message' => 'Cette route est réservée aux bibliothèques du réseau.',
                ]],
            ], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        return $next($request);
    }
}
