<?php

namespace App\Http\Controllers\Api\App;

use App\Events\RechercheReseauTerminee;
use App\Http\Controllers\Controller;
use App\Jobs\InterrogerPairRechercheJob;
use App\Models\Bibliotheque;
use App\Models\Recherche;
use App\Models\User;
use App\Services\Babel\RechercheService;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class RechercheReseauController extends Controller
{
    public function store(Request $request, Moteur $moteur, RechercheService $service): JsonResponse
    {
        $identifiant = $request->input('identifiant');
        if (! is_string($identifiant) || preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $identifiant) !== 1) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_PARAMETER',
                    'champ' => 'identifiant',
                    'message' => "L'identifiant doit être un UUID v4 valide.",
                ]],
            ], 422);
        }

        $cleCache = "recherche_reseau:{$identifiant}";
        if (Cache::has($cleCache)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_ALREADY_EXISTS',
                    'champ' => 'identifiant',
                    'message' => 'Une recherche avec cet identifiant existe déjà.',
                ]],
            ], 409);
        }

        $reponse = $service->chercher(
            $request->input('texte'),
            $request->input('mode'),
            $moteur,
        );

        if (! $reponse['ok']) {
            return response()->json(['erreurs' => $reponse['erreurs']], $reponse['statut']);
        }

        $resultatLocal = $reponse['resultat'];

        $auth = auth('sanctum')->user();
        if ($auth instanceof User) {
            Recherche::create([
                'utilisateur_id' => $auth->id,
                'texte' => $resultatLocal['texte_normalise'],
                'mode' => $resultatLocal['mode'],
                'portee' => 'reseau',
            ]);
        }

        $pairs = Bibliotheque::query()
            ->where('est_locale', false)
            ->orderBy('nom')
            ->get();

        $pairsEnLigne = $pairs->where('etat', 'en_ligne')->values();
        /** @var list<string> $interroges */
        $interroges = array_values(array_map('strval', $pairsEnLigne->pluck('identifiant')->all()));
        /** @var list<string> $absents */
        $absents = array_values(array_map('strval', $pairs->where('etat', '!=', 'en_ligne')->pluck('identifiant')->all()));

        $etat = [
            'identifiant' => $identifiant,
            'texte_normalise' => $resultatLocal['texte_normalise'],
            'mode' => $resultatLocal['mode'],
            'etat' => $interroges === [] ? 'terminee' : 'en_cours',
            'locale' => [
                'bibliotheque' => $resultatLocal['bibliotheque'],
                'adresse' => $resultatLocal['adresse'],
            ],
            'interroges' => $interroges,
            'absents' => $absents,
            'resultats' => [],
            'lancee_le' => now()->toIso8601String(),
        ];

        if (! Cache::add($cleCache, $etat, now()->addMinutes(15))) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_ALREADY_EXISTS',
                    'champ' => 'identifiant',
                    'message' => 'Une recherche avec cet identifiant existe déjà.',
                ]],
            ], 409);
        }

        if ($interroges === []) {
            try {
                RechercheReseauTerminee::dispatch($identifiant, 0, 0, $absents);
            } catch (\Throwable $e) {
                Log::warning("Diffusion Reverb ignorée pour la recherche {$identifiant} : {$e->getMessage()}");
            }
        } else {
            foreach ($pairsEnLigne as $pair) {
                InterrogerPairRechercheJob::dispatch(
                    $identifiant,
                    $pair->id,
                    $resultatLocal['texte_normalise'],
                    $resultatLocal['mode'],
                );
            }
        }

        return response()->json([
            'identifiant' => $identifiant,
            'texte_normalise' => $resultatLocal['texte_normalise'],
            'mode' => $resultatLocal['mode'],
            'locale' => $etat['locale'],
            'interroges' => $interroges,
            'absents' => $absents,
            'delai_pair_ms' => (int) config('babel.delai_pair_ms', 2000),
            'canal' => "recherche-reseau.{$identifiant}",
        ], 202);
    }

    public function show(string $identifiant): JsonResponse
    {
        $etat = Cache::get("recherche_reseau:{$identifiant}");

        if (! is_array($etat)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_NOT_FOUND',
                    'champ' => 'identifiant',
                    'message' => "Cette recherche réseau n'existe pas ou a expiré.",
                ]],
            ], 404);
        }

        return response()->json($etat);
    }
}
