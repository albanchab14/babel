<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Resources\BibliothequeResource;
use App\Models\Bibliotheque;
use App\Models\Reglage;
use App\Services\Babel\BibliothequeLocaleService;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InfosController extends Controller
{
    public function infos(Moteur $moteur, BibliothequeLocaleService $bibliotheques): JsonResponse
    {
        $locale = $bibliotheques->locale($moteur);
        $inscriptionsOuvertes = Reglage::find('inscriptions_ouvertes')?->valeur !== '0';

        $n = gmp_pow(strlen(Moteur::ALPHABET), Moteur::LONGUEUR_PAGE);
        $pagesParHexagone = Moteur::MURS * Moteur::ETAGERES * Moteur::VOLUMES * Moteur::PAGES;
        $dernierHexagone = gmp_strval(gmp_div_q(gmp_sub($n, 1), $pagesParHexagone), 36);

        return response()->json([
            'identifiant' => $locale->identifiant,
            'nom' => $locale->nom,
            'description' => $locale->description ?? '',
            'empreinte_cle' => $moteur->empreinte(),
            'algorithme' => Moteur::ALGORITHME,
            'contrat' => config('babel.contrat', '1.1.0'),
            'application_web' => config('app.frontend_url') ?: null,
            'inscriptions_ouvertes' => $inscriptionsOuvertes,
            'constantes' => [
                'alphabet' => Moteur::ALPHABET,
                'longueur_page' => Moteur::LONGUEUR_PAGE,
                'murs' => Moteur::MURS,
                'etageres' => Moteur::ETAGERES,
                'volumes' => Moteur::VOLUMES,
                'pages' => Moteur::PAGES,
                'longueur_max_hexagone' => Moteur::LONGUEUR_MAX_HEXAGONE,
                'dernier_hexagone' => $dernierHexagone,
            ],
            'limites' => [
                'taille_lot_max' => 50,
                'annotation_max' => 2000,
                'motif_signalement_max' => 500,
                'nom_collection_max' => 100,
                'description_collection_max' => 1000,
                'pseudo_max' => 30,
                'mot_de_passe_min' => 8,
                'duree_lien_visiteur_jours' => (int) config('babel.duree_lien_visiteur_jours', 30),
                'import_max_octets' => 10485760,
            ],
            'reseau' => [
                'delai_pair_ms' => (int) config('babel.delai_pair_ms', 2000),
            ],
            'temps_reel' => $this->tempsReel(),
        ]);
    }

    /**
     * @return array{protocole: string, cle: string, hote: string, port: int, tls: bool}|null
     */
    private function tempsReel(): ?array
    {
        $cle = config('broadcasting.connections.reverb.key');
        if (config('broadcasting.default') !== 'reverb' || ! is_string($cle) || $cle === '') {
            return null;
        }

        return [
            'protocole' => 'pusher',
            'cle' => $cle,
            'hote' => (string) config('broadcasting.connections.reverb.options.host', 'localhost'),
            'port' => (int) config('broadcasting.connections.reverb.options.port', 8080),
            'tls' => config('broadcasting.connections.reverb.options.scheme', 'http') === 'https',
        ];
    }

    public function bibliotheques(Request $request, Moteur $moteur, BibliothequeLocaleService $bibliotheques): JsonResponse
    {
        // S'assure que la bibliothèque locale existe
        $bibliotheques->locale($moteur);

        $elements = BibliothequeResource::collection(
            Bibliotheque::query()
                ->orderByDesc('est_locale')
                ->orderBy('nom')
                ->get(),
        )->resolve($request);

        return response()->json(['elements' => $elements]);
    }
}
