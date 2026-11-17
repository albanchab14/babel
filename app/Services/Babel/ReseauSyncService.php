<?php

namespace App\Services\Babel;

use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Illuminate\Support\Facades\Http;

class ReseauSyncService
{
    public function __construct(
        private readonly ClientPairService $clientPair,
        private readonly NormaliseurTexte $normaliseur,
    ) {}

    /**
     * Interroge GET /api/v1/identite sur chaque pair et met à jour son état et son empreinte de clé.
     *
     * @return array{verifies: int, en_ligne: int, hors_ligne: int, cles_changees: int}
     */
    public function verifierPairs(): array
    {
        $pairs = Bibliotheque::query()
            ->where('est_locale', false)
            ->where('url_actuelle', '!=', '')
            ->get();

        $enLigne = 0;
        $horsLigne = 0;
        $clesChangees = 0;

        foreach ($pairs as $pair) {
            $url = rtrim($pair->url_actuelle, '/').'/api/v1/identite';

            try {
                $response = Http::timeout(2)->acceptJson()->get($url);
            } catch (\Throwable) {
                $this->clientPair->enregistrerEchec($pair);
                if ($pair->fresh()->etat === 'hors_ligne') {
                    $horsLigne++;
                }
                continue;
            }

            if ($response->status() === 429) {
                continue;
            }

            $data = $response->json();
            if (! $response->successful() || ! is_array($data) || ! isset($data['empreinte_cle'], $data['nom'])) {
                $this->clientPair->enregistrerEchec($pair);
                if ($pair->fresh()->etat === 'hors_ligne') {
                    $horsLigne++;
                }
                continue;
            }

            $nouvelleEmpreinte = (string) $data['empreinte_cle'];
            $cleChangee = $pair->empreinte_cle !== null && $pair->empreinte_cle !== $nouvelleEmpreinte;

            $pair->forceFill([
                'nom' => (string) $data['nom'],
                'description' => (string) ($data['description'] ?? ''),
                'empreinte_cle' => $nouvelleEmpreinte,
                'cle_changee_le' => $cleChangee ? now() : $pair->cle_changee_le,
                'echecs_consecutifs' => 0,
                'etat' => 'en_ligne',
                'dernier_contact_le' => now(),
            ])->save();

            $enLigne++;
            if ($cleChangee) {
                $clesChangees++;
            }
        }

        return [
            'verifies' => $pairs->count(),
            'en_ligne' => $enLigne,
            'hors_ligne' => $horsLigne,
            'cles_changees' => $clesChangees,
        ];
    }

    /**
     * Relève GET /api/v1/textes-bannis sur chaque pair en ligne et enregistre les nouveaux textes en statut `propose`.
     *
     * @return array{pairs_interroges: int, nouveaux: int}
     */
    public function releverTextesBannis(): array
    {
        $jeton = (string) config('babel.network_token', '');
        $pairs = Bibliotheque::query()
            ->where('est_locale', false)
            ->where('etat', 'en_ligne')
            ->where('url_actuelle', '!=', '')
            ->get();

        $nouveaux = 0;

        foreach ($pairs as $pair) {
            $url = rtrim($pair->url_actuelle, '/').'/api/v1/textes-bannis';

            try {
                $response = Http::timeout(2)
                    ->acceptJson()
                    ->withToken($jeton)
                    ->get($url);
            } catch (\Throwable) {
                $this->clientPair->enregistrerEchec($pair);
                continue;
            }

            if ($response->status() === 429) {
                continue;
            }

            $elements = $response->json('elements');
            if (! $response->successful() || ! is_array($elements)) {
                $this->clientPair->enregistrerEchec($pair);
                continue;
            }

            $this->clientPair->enregistrerSucces($pair);

            foreach ($elements as $el) {
                if (! is_array($el) || ! is_string($el['texte'] ?? null)) {
                    continue;
                }

                $texteNormalise = $this->normaliseur->normaliser($el['texte']);
                if ($texteNormalise === '') {
                    continue;
                }

                $empreinte = hash('sha256', $texteNormalise);
                if (TexteBanni::where('empreinte', $empreinte)->exists()) {
                    continue;
                }

                TexteBanni::create([
                    'texte' => $texteNormalise,
                    'empreinte' => $empreinte,
                    'motif' => is_string($el['motif'] ?? null) ? $el['motif'] : null,
                    'origine_id' => $pair->id,
                    'statut' => 'propose',
                    'decide_le' => null,
                ]);

                $nouveaux++;
            }
        }

        return [
            'pairs_interroges' => $pairs->count(),
            'nouveaux' => $nouveaux,
        ];
    }
}
