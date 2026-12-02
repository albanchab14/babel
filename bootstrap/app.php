<?php

use Babel\Moteur\Erreur\CleInvalide;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $proxiesBrut = env('TRUSTED_PROXIES', '127.0.0.1,::1');
        $proxies = is_string($proxiesBrut) && trim($proxiesBrut) !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $proxiesBrut))))
            : [];
        if ($proxies !== []) {
            $middleware->trustProxies(at: $proxies);
        }

        $middleware->trimStrings(except: [
            'texte',
            'passage',
            'adresse',
            'adresses.*',
            'mot_de_passe',
            'mot_de_passe_actuel',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (CleInvalide $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_INTERNAL',
                        'champ' => null,
                        'message' => 'Erreur de configuration du moteur.',
                    ]],
                ], 500);
            }

            return null;
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $erreurs = [];
            foreach ($e->errors() as $champ => $messages) {
                $erreurs[] = [
                    'code' => 'ERR_INVALID_PARAMETER',
                    'champ' => $champ,
                    'message' => $messages[0] ?? 'Paramètre invalide.',
                ];
            }

            return response()->json(['erreurs' => $erreurs], 422);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_UNAUTHENTICATED',
                    'champ' => null,
                    'message' => 'Connectez-vous pour continuer.',
                ]],
            ], 401);
        });

        $exceptions->render(function (NotFoundHttpException|ModelNotFoundException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_NOT_FOUND',
                    'champ' => null,
                    'message' => "Cette ressource n'existe pas ou n'est pas visible.",
                ]],
            ], 404);
        });
    })->create();
