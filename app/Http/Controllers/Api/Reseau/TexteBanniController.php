<?php

namespace App\Http\Controllers\Api\Reseau;

use App\Http\Controllers\Controller;
use App\Models\TexteBanni;
use App\Services\Babel\BibliothequeLocaleService;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;

class TexteBanniController extends Controller
{
    public function __invoke(Moteur $moteur, BibliothequeLocaleService $bibliotheques): JsonResponse
    {
        $locale = $bibliotheques->locale($moteur);

        $elements = TexteBanni::query()
            ->where('origine_id', $locale->id)
            ->where('statut', 'applique')
            ->orderByDesc('decide_le')
            ->get()
            ->map(fn (TexteBanni $b): array => [
                'texte' => $b->texte,
                'empreinte' => $b->empreinte,
                'motif' => $b->motif,
                'banni_le' => ($b->decide_le ?? $b->created_at)->toIso8601String(),
            ])
            ->values();

        return response()->json(
            ['elements' => $elements],
            200,
            ['Cache-Control' => 'no-store'],
        );
    }
}
