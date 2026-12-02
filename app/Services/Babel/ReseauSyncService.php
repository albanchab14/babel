<?php

namespace App\Services\Babel;

use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Babel\Moteur\Moteur;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class ReseauSyncService
{
    public function __construct(
        private readonly ClientPairService $clientPair,
        private readonly NormaliseurTexte $normaliseur,
        private readonly BibliothequeLocaleService $bibliotheques,
        private readonly ValidateurReponsePair $validateurReponse,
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
    public function annoncerAnnuaire(Moteur $moteur): array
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

        $bilan = $this->synchroniserPairsDepuisAnnuaire(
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
    public function lirePairsAnnuaire(Moteur $moteur): array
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
        $bilan = $this->synchroniserPairsDepuisAnnuaire($pairs, $locale->identifiant);

        return [
            'ok' => true,
            'ignore' => false,
            'message' => null,
            'pairs' => $bilan['synchronises'],
            'cles_changees' => $bilan['cles_changees'],
        ];
    }

    /**
     * Synchronise les enregistrements de la table `bibliotheques` à partir des pairs retournés par l'annuaire.
     *
     * @param  array<int, mixed>  $pairs
     * @return array{synchronises: int, cles_changees: int}
     */
    public function synchroniserPairsDepuisAnnuaire(array $pairs, string $identifiantLocal): array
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

            $derniereAnnonceLe = null;
            if (is_string($pairData['derniere_annonce_le'] ?? null) && $pairData['derniere_annonce_le'] !== '') {
                try {
                    $derniereAnnonceLe = Carbon::parse($pairData['derniere_annonce_le']);
                } catch (\Throwable) {
                    $derniereAnnonceLe = null;
                }
            }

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
            if (! $response->successful() || ! $this->validateurReponse->validerIdentite($data)) {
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

            $data = $response->json();
            if (! $response->successful() || ! $this->validateurReponse->validerTextesBannis($data)) {
                $this->clientPair->enregistrerEchec($pair);
                continue;
            }

            $elements = $data['elements'];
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
