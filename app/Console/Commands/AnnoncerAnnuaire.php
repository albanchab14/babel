<?php

namespace App\Console\Commands;

use App\Models\Bibliotheque;
use App\Services\Babel\BibliothequeLocaleService;
use Babel\Moteur\Moteur;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class AnnoncerAnnuaire extends Command
{
    protected $signature = 'babel:annoncer-annuaire';

    protected $description = "S'annonce auprès de l'annuaire du réseau et met à jour la liste des pairs";

    public function handle(Moteur $moteur, BibliothequeLocaleService $bibliotheques): int
    {
        $annuaireUrl = config('babel.annuaire_url');
        $secret = config('babel.annuaire_secret');

        if (! is_string($annuaireUrl) || $annuaireUrl === '' || ! is_string($secret) || $secret === '') {
            $this->warn('BABEL_ANNUAIRE_URL ou BABEL_ANNUAIRE_SECRET non configuré : annonce ignorée.');

            return self::SUCCESS;
        }

        $locale = $bibliotheques->locale($moteur);
        $publicUrl = (string) config('babel.public_url', 'http://localhost:8000');

        $response = Http::timeout(5)
            ->acceptJson()
            ->withToken($secret)
            ->post(rtrim($annuaireUrl, '/').'/annonce', [
                'identifiant' => $locale->identifiant,
                'url' => rtrim($publicUrl, '/'),
            ]);

        if (! $response->successful()) {
            $this->error("Échec de l'annonce auprès de l'annuaire (HTTP {$response->status()}).");

            return self::FAILURE;
        }

        $pairs = $response->json('bibliotheques') ?? $response->json('elements') ?? [];
        $misAJour = 0;

        if (is_array($pairs)) {
            foreach ($pairs as $pairData) {
                if (! is_array($pairData) || ! is_string($pairData['identifiant'] ?? null) || ! is_string($pairData['url'] ?? $pairData['url_actuelle'] ?? null)) {
                    continue;
                }

                $identifiant = $pairData['identifiant'];
                if ($identifiant === $locale->identifiant) {
                    continue;
                }

                Bibliotheque::updateOrCreate(
                    ['identifiant' => $identifiant],
                    [
                        'nom' => (string) ($pairData['nom'] ?? $identifiant),
                        'url_actuelle' => rtrim((string) ($pairData['url'] ?? $pairData['url_actuelle']), '/'),
                        'est_locale' => false,
                        'vue_annuaire_le' => now(),
                    ],
                );

                $misAJour++;
            }
        }

        $this->info("Annonce réussie. {$misAJour} pair(s) synchronisé(s) depuis l'annuaire.");

        return self::SUCCESS;
    }
}
