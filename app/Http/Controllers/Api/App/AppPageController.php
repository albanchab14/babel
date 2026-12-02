<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Recherche;
use App\Models\User;
use App\Services\Babel\ActiviteService;
use App\Services\Babel\BibliothequeLocaleService;
use App\Services\Babel\ClientPairService;
use App\Services\Babel\GenerateurAdresseAleatoire;
use App\Services\Babel\RechercheService;
use App\Services\Babel\ValidateurAdresse;
use Babel\Moteur\Erreur\CodeErreur;
use Babel\Moteur\Erreur\ErreurMoteur;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppPageController extends Controller
{
    public function hasard(
        Moteur $moteur,
        GenerateurAdresseAleatoire $generateur,
        BibliothequeLocaleService $bibliotheques,
    ): JsonResponse {
        $locale = $bibliotheques->locale($moteur);

        return response()->json([
            'bibliotheque' => $locale->identifiant,
            'adresse' => $generateur->auHasard(),
        ]);
    }

    public function show(
        Request $request,
        string $adresse,
        Moteur $moteur,
        ActiviteService $activite,
        BibliothequeLocaleService $bibliotheques,
        ValidateurAdresse $validateur,
        ClientPairService $clientPair,
    ): JsonResponse {
        $locale = $bibliotheques->locale($moteur);
        $identifiantBib = $request->query('bibliotheque');

        if (is_string($identifiantBib) && $identifiantBib !== '' && $identifiantBib !== $locale->identifiant) {
            $bibCible = Bibliotheque::firstWhere('identifiant', $identifiantBib);
            if (! $bibCible) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_UNKNOWN_LIBRARY',
                        'champ' => 'bibliotheque',
                        'message' => 'Cette bibliothèque ne fait pas partie du réseau.',
                    ]],
                ], 404);
            }
        } else {
            $bibCible = $locale;
        }

        if ($bibCible->est_locale) {
            try {
                $texte = $moteur->lire($adresse);
            } catch (ErreurMoteur $e) {
                $seulementHorsLimites = collect($e->erreurs())
                    ->every(fn ($err) => $err->code === CodeErreur::HorsLimites);

                return response()->json(
                    ['erreurs' => $e->versTableau()],
                    $seulementHorsLimites ? 404 : 422,
                );
            }
        } else {
            $validation = $validateur->valider($adresse);
            if (! $validation['valide'] || $validation['niveau'] !== 'page') {
                $erreurs = $validation['valide']
                    ? [['code' => 'ERR_INVALID_ADDRESS_SYNTAX', 'champ' => 'page', 'message' => 'La page est absente ou mal écrite.']]
                    : $validation['erreurs'];

                $seulementHorsLimites = collect($erreurs)
                    ->every(fn (array $err) => $err['code'] === CodeErreur::HorsLimites->value);

                return response()->json(
                    ['erreurs' => $erreurs],
                    $seulementHorsLimites ? 404 : 422,
                );
            }

            $resPair = $clientPair->lirePage($bibCible, $adresse);
            if (! $resPair['ok']) {
                $headers = isset($resPair['retry_after']) ? ['Retry-After' => (string) $resPair['retry_after']] : [];

                return response()->json(['erreurs' => $resPair['erreurs']], $resPair['statut'], $headers);
            }

            $texte = $resPair['texte'];
        }

        $activite->enregistrerPageLue();

        $auth = auth('sanctum')->user();
        $user = $auth instanceof User ? $auth : null;
        $adresseLivre = substr($adresse, 0, (int) strrpos($adresse, ':'));
        $adresseModel = Adresse::query()
            ->where('bibliotheque_id', $bibCible->id)
            ->where('empreinte', hash('sha256', $adresse))
            ->with('texteBanni')
            ->first();

        $score = 0;
        $monVote = null;
        $marquePage = null;
        $annotations = [];

        if ($adresseModel) {
            $score = (int) $adresseModel->votes()->sum('valeur') + $adresseModel->marquePages()->count();

            if ($user) {
                $vote = $adresseModel->votes()->where('utilisateur_id', $user->id)->value('valeur');
                $monVote = $vote !== null ? (int) $vote : null;

                $mp = $adresseModel->marquePages()->where('utilisateur_id', $user->id)->first();
                if ($mp) {
                    $marquePage = [
                        'id' => (string) $mp->id,
                        'titre' => $mp->titre,
                    ];
                }
            }

            $pageBannie = $adresseModel->texteBanni?->statut === 'applique';

            $annotations = ($pageBannie && ! $user)
                ? []
                : Annotation::query()
                    ->where('adresse_id', $adresseModel->id)
                    ->with('utilisateur')
                    ->where(function ($q) use ($user, $pageBannie): void {
                        if (! $pageBannie) {
                            $q->where(fn ($pub) => $pub->where('est_publique', true)->whereNull('masque_le'));
                        }
                        if ($user) {
                            $q->orWhere('utilisateur_id', $user->id);
                        }
                    })
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->get()
                    ->map(fn (Annotation $a): array => [
                        'id' => (string) $a->id,
                        'bibliotheque' => $bibCible->identifiant,
                        'adresse' => $adresse,
                        'contenu' => $a->contenu,
                        'est_publique' => $a->est_publique,
                        'masquee' => $a->masque_le !== null || $pageBannie,
                        'a_convertir' => false,
                        'auteur' => [
                            'pseudo' => $a->utilisateur->pseudo,
                        ],
                        'est_a_moi' => $user !== null && $a->utilisateur_id === $user->id,
                        'cree_le' => $a->created_at->toIso8601String(),
                        'maj_le' => $a->updated_at->toIso8601String(),
                    ])
                    ->values()
                    ->all();
        }

        return response()->json([
            'bibliotheque' => $bibCible->identifiant,
            'adresse' => $adresse,
            'adresse_livre' => $adresseLivre,
            'texte' => $texte,
            'score' => $score,
            'mon_vote' => $monVote,
            'marque_page' => $marquePage,
            'annotations' => $annotations,
        ]);
    }

    public function rechercher(Request $request, Moteur $moteur, RechercheService $service): JsonResponse
    {
        $reponse = $service->chercher(
            $request->input('texte'),
            $request->input('mode'),
            $moteur,
        );

        if (! $reponse['ok']) {
            return response()->json(['erreurs' => $reponse['erreurs']], $reponse['statut']);
        }

        $resultat = $reponse['resultat'];

        $auth = auth('sanctum')->user();
        if ($auth instanceof User) {
            Recherche::create([
                'utilisateur_id' => $auth->id,
                'texte' => $resultat['texte_normalise'],
                'mode' => $resultat['mode'],
                'portee' => 'locale',
            ]);
        }

        return response()->json($resultat);
    }
}
