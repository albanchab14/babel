<?php

namespace App\Services\Babel;

use App\Models\Bibliotheque;
use Babel\Moteur\Moteur;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class AnnuaireSyncService
{
    public function __construct(
        private readonly BibliothequeLocaleService $bibliotheques,
    ) {}

    /**
     * Annonce la bibliothèque locale auprès de l'annuaire et synchronise les pairs reçus.
     *
     * @return array{
     *     ok: bool,
     *     ignore: bool,
     *     message: string|null,
     *     pairs: int,
     *     cles_changees: int,
     *     avertissements: array<int, mixed>,
     *     annonce_suivante_s: int|null
     * }
     */
    public function annoncer(Moteur $moteur): array
    {
        $annuaire = config('babel.annuaire');
        $secret = config('babel.secret_annonce');

        if (! is_string($annuaire) || $annuaire === '' || ! is_string($secret) || $secret === '') {
            return [
                'ok' => false,
                'ignore' => true,
                'message' => 'BABEL_ANNUAIRE ou BABEL_SECRET_ANNONCE non configuré : annonce ignorée.',
                'pairs' => 0,
                'cles_changees' => 0,
                'avertissements' => [],
                'annonce_suivante_s' => null,
            ];
        }

        $locale = $this->bibliotheques->locale($moteur);
        $urlLocale = rtrim((string) config('app.url', 'http://localhost:8000'), '/');

        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->withToken($secret)
                ->post(rtrim($annuaire, '/').'/api/v1/annonce', [
                    'url' => $urlLocale,
                ]);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'ignore' => false,
                'message' => "Erreur réseau lors de l'annonce auprès de l'annuaire : {$e->getMessage()}",
                'pairs' => 0,
                'cles_changees' => 0,
                'avertissements' => [],
                'annonce_suivante_s' => null,
            ];
        }

        if (! $response->successful()) {
            return [
                'ok' => false,
                'ignore' => false,
                'message' => "Échec de l'annonce auprès de l'annuaire (HTTP {$response->status()}).",
                'pairs' => 0,
                'cles_changees' => 0,
                'avertissements' => [],
                'annonce_suivante_s' => null,
            ];
        }

        $pairs = $response->json('pairs');
        $avertissements = $response->json('avertissements');
        $annonceSuivante = $response->json('annonce_suivante_s');

        $bilan = $this->synchroniserPairs(
            is_array($pairs) ? $pairs : [],
            $locale->identifiant,
        );

        return [
            'ok' => true,
            'ignore' => false,
            'message' => null,
            'pairs' => $bilan['synchronises'],
            'cles_changees' => $bilan['cles_changees'],
            'avertissements' => is_array($avertissements) ? $avertissements : [],
            'annonce_suivante_s' => is_numeric($annonceSuivante) ? (int) $annonceSuivante : null,
        ];
    }

    /**
     * Relit la liste des pairs depuis GET {annuaire}/api/v1/pairs et met à jour la base locale.
     *
     * @return array{ok: bool, ignore: bool, message: string|null, pairs: int, cles_changees: int}
     */
    public function lirePairs(Moteur $moteur): array
    {
        $annuaire = config('babel.annuaire');
        $secret = config('babel.secret_annonce');

        if (! is_string($annuaire) || $annuaire === '' || ! is_string($secret) || $secret === '') {
            return [
                'ok' => false,
                'ignore' => true,
                'message' => 'BABEL_ANNUAIRE ou BABEL_SECRET_ANNONCE non configuré : lecture ignorée.',
                'pairs' => 0,
                'cles_changees' => 0,
            ];
        }

        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->withToken($secret)
                ->get(rtrim($annuaire, '/').'/api/v1/pairs');
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'ignore' => false,
                'message' => "Erreur réseau lors de la lecture des pairs : {$e->getMessage()}",
                'pairs' => 0,
                'cles_changees' => 0,
            ];
        }

        if (! $response->successful()) {
            return [
                'ok' => false,
                'ignore' => false,
                'message' => "Échec de la lecture des pairs auprès de l'annuaire (HTTP {$response->status()}).",
                'pairs' => 0,
                'cles_changees' => 0,
            ];
        }

        $json = $response->json();
        $pairs = is_array($json) && is_array($json['pairs'] ?? null)
            ? $json['pairs']
            : (is_array($json) && array_is_list($json) ? $json : []);

        $locale = $this->bibliotheques->locale($moteur);
        $bilan = $this->synchroniserPairs($pairs, $locale->identifiant);

        return [
            'ok' => true,
            'ignore' => false,
            'message' => null,
            'pairs' => $bilan['synchronises'],
            'cles_changees' => $bilan['cles_changees'],
        ];
    }

    /**
     * @param  array<int, mixed>  $pairs
     * @return array{synchronises: int, cles_changees: int}
     */
    public function synchroniserPairs(array $pairs, string $identifiantLocal): array
    {
        $synchronises = 0;
        $clesChangees = 0;

        foreach ($pairs as $pairData) {
            if (! is_array($pairData) || ! is_string($pairData['identifiant'] ?? null) || $pairData['identifiant'] === '') {
                continue;
            }

            $identifiant = $pairData['identifiant'];
            if ($identifiant === $identifiantLocal || $identifiant === 'alban-babel') {
                continue;
            }

            $urlRaw = $pairData['url'] ?? $pairData['url_actuelle'] ?? null;
            if (! is_string($urlRaw) || $urlRaw === '') {
                continue;
            }

            $existant = Bibliotheque::firstWhere('identifiant', $identifiant);
            if ($existant !== null && $existant->est_locale) {
                continue;
            }

            $nom = is_string($pairData['nom'] ?? null) && $pairData['nom'] !== ''
                ? $pairData['nom']
                : $identifiant;
            $url = rtrim($urlRaw, '/');
            $empreinte = is_string($pairData['empreinte_cle'] ?? null) && $pairData['empreinte_cle'] !== ''
                ? $pairData['empreinte_cle']
                : null;

            $cleChangee = $existant !== null
                && $existant->empreinte_cle !== null
                && $empreinte !== null
                && $existant->empreinte_cle !== $empreinte;

            $derniereAnnonceLe = $this->parserDate($pairData['derniere_annonce_le'] ?? null);

            if (array_key_exists('en_ligne', $pairData)) {
                if ((bool) $pairData['en_ligne'] === true) {
                    $etat = 'en_ligne';
                    $echecsConsecutifs = 0;
                    $dernierContactLe = $derniereAnnonceLe ?? now();
                } else {
                    $etat = 'hors_ligne';
                    $echecsConsecutifs = $existant?->echecs_consecutifs ?? 0;
                    $dernierContactLe = $existant?->dernier_contact_le ?? $derniereAnnonceLe;
                }
            } else {
                $etat = $existant?->etat ?? 'inconnu';
                $echecsConsecutifs = $existant?->echecs_consecutifs ?? 0;
                $dernierContactLe = $existant?->dernier_contact_le ?? $derniereAnnonceLe;
            }

            $attributs = [
                'nom' => $nom,
                'url_actuelle' => $url,
                'est_locale' => false,
                'etat' => $etat,
                'echecs_consecutifs' => $echecsConsecutifs,
                'dernier_contact_le' => $dernierContactLe,
                'vue_annuaire_le' => now(),
                'empreinte_cle' => $empreinte ?? $existant?->empreinte_cle,
                'cle_changee_le' => $cleChangee ? now() : $existant?->cle_changee_le,
            ];

            if ($existant !== null) {
                $existant->forceFill($attributs)->save();
            } else {
                Bibliotheque::create(['identifiant' => $identifiant] + $attributs);
            }

            $synchronises++;
            if ($cleChangee) {
                $clesChangees++;
            }
        }

        return [
            'synchronises' => $synchronises,
            'cles_changees' => $clesChangees,
        ];
    }

    private function parserDate(mixed $valeur): ?Carbon
    {
        if (! is_string($valeur) || $valeur === '') {
            return null;
        }

        try {
            return Carbon::parse($valeur);
        } catch (\Throwable) {
            return null;
        }
    }
}
