<?php

namespace App\Providers;

use App\Models\Reglage;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
        RateLimiter::for('babel-api', function (Request $request): Limit {
            $limite = 60;

            try {
                if (Schema::hasTable('reglages')) {
                    $valeur = Reglage::find('api_rate_limit')?->valeur;
                    if ($valeur !== null && is_numeric($valeur)) {
                        $limite = max(60, (int) $valeur);
                    }
                }
            } catch (\Throwable) {
                $limite = 60;
            }

            return Limit::perMinute($limite)
                ->by($request->ip() ?: '127.0.0.1')
                ->response(function (Request $request, array $headers) {
                    $retryAfter = (int) ($headers['Retry-After'] ?? 60);

                    return response()->json([
                        'erreurs' => [[
                            'code' => 'ERR_TOO_MANY_REQUESTS',
                            'champ' => null,
                            'message' => "Trop de requêtes, réessayez dans {$retryAfter} secondes.",
                        ]],
                    ], 429, $headers);
                });
        });
    }
}
