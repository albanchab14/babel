<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Bibliotheque;
use App\Models\MarquePage;
use App\Services\Babel\AdresseEnregistrementService;
use App\Services\Babel\ValidateurAdresse;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MarquePageController extends Controller
{
    public function index(Request $request, ValidateurAdresse $validateur): JsonResponse
    {
        $valide = $request->validate([
            'lot' => ['sometimes', 'integer', 'min:1'],
            'taille' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'bibliotheque' => ['sometimes', 'string'],
            'livre' => ['sometimes', 'string'],
        ]);

        $lot = (int) ($valide['lot'] ?? 1);
        $taille = (int) ($valide['taille'] ?? 20);

        $requete = MarquePage::query()
            ->where('utilisateur_id', $request->user()->id)
            ->with('adresse.bibliotheque');

        if (isset($valide['bibliotheque'])) {
            $bib = Bibliotheque::firstWhere('identifiant', $valide['bibliotheque']);
            if (! $bib) {
                $requete->whereRaw('1 = 0');
            } else {
                $requete->whereHas('adresse', fn ($q) => $q->where('bibliotheque_id', $bib->id));
            }
        }

        if (isset($valide['livre'])) {
            $validation = $validateur->valider($valide['livre']);
            if (! $validation['valide'] || $validation['niveau'] !== 'livre') {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'livre',
                        'message' => "L'adresse du livre est invalide.",
                    ]],
                ], 422);
            }

            $empreinteLivre = hash('sha256', $valide['livre']);
            $requete->whereHas('adresse', fn ($q) => $q->where('empreinte_livre', $empreinteLivre));
        }

        $requete->orderByDesc('created_at')->orderByDesc('id');

        $total = $requete->count();
        $elements = $requete
            ->forPage($lot, $taille)
            ->get()
            ->map(fn (MarquePage $mp): array => $this->formater($mp))
            ->values();

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $elements,
        ]);
    }

    public function store(
        Request $request,
        Moteur $moteur,
        AdresseEnregistrementService $adresses,
    ): JsonResponse {
        $valide = $request->validate([
            'bibliotheque' => ['sometimes', 'nullable', 'string'],
            'adresse' => ['required', 'string'],
            'titre' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $res = $adresses->validerEtEnregistrer(
            $valide['adresse'],
            $valide['bibliotheque'] ?? null,
            $moteur,
        );
        if (! $res['ok']) {
            return response()->json(['erreurs' => $res['erreurs']], $res['statut']);
        }

        $adresseModel = $res['adresse'];
        $existe = MarquePage::query()
            ->where('utilisateur_id', $request->user()->id)
            ->where('adresse_id', $adresseModel->id)
            ->exists();

        if ($existe) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_ALREADY_EXISTS',
                    'champ' => 'adresse',
                    'message' => 'Cette page est déjà dans vos marque-pages.',
                ]],
            ], 409);
        }

        $mp = MarquePage::create([
            'utilisateur_id' => $request->user()->id,
            'adresse_id' => $adresseModel->id,
            'titre' => $valide['titre'] ?? null,
        ]);

        $mp->load('adresse.bibliotheque');

        return response()->json($this->formater($mp), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $mp = MarquePage::query()
            ->whereKey($id)
            ->where('utilisateur_id', $request->user()->id)
            ->with('adresse.bibliotheque')
            ->first();

        if (! $mp) {
            return $this->introuvable();
        }

        $valide = $request->validate([
            'titre' => ['present', 'nullable', 'string', 'max:100'],
        ]);

        $mp->forceFill(['titre' => $valide['titre']])->save();

        return response()->json($this->formater($mp));
    }

    public function destroy(Request $request, string $id): JsonResponse|Response
    {
        $mp = MarquePage::query()
            ->whereKey($id)
            ->where('utilisateur_id', $request->user()->id)
            ->first();

        if (! $mp) {
            return $this->introuvable();
        }

        $mp->delete();

        return response()->noContent();
    }

    /**
     * @return array{id: string, bibliotheque: string, adresse: string, titre: string|null, a_convertir: bool, cree_le: string}
     */
    private function formater(MarquePage $mp): array
    {
        return [
            'id' => (string) $mp->id,
            'bibliotheque' => $mp->adresse->bibliotheque->identifiant,
            'adresse' => $mp->adresse->formater(),
            'titre' => $mp->titre,
            'a_convertir' => (bool) $mp->adresse->a_convertir,
            'cree_le' => $mp->created_at->toIso8601String(),
        ];
    }

    private function introuvable(): JsonResponse
    {
        return response()->json([
            'erreurs' => [[
                'code' => 'ERR_NOT_FOUND',
                'champ' => 'id',
                'message' => "Cette ressource n'existe pas ou n'est pas visible.",
            ]],
        ], 404);
    }
}
