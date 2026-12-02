<?php

namespace App\Services\Babel;

class ValidateurImportService
{
    public function __construct(
        private readonly ValidateurAdresse $validateur,
    ) {}

    /**
     * @param  array<mixed>  $data
     * @return list<array{code: string, champ: string|null, message: string}>
     */
    public function valider(array $data): array
    {
        $erreurs = [];
        $ajouter = function (?string $champ, string $message) use (&$erreurs): void {
            $erreurs[] = [
                'code' => 'ERR_INVALID_IMPORT',
                'champ' => $champ,
                'message' => $message,
            ];
        };

        if (($data['format'] ?? null) !== 'babel-export/v1') {
            $ajouter('format', 'Le format doit être babel-export/v1.');
        }

        foreach (['exporte_le', 'bibliotheque', 'profil', 'marque_pages', 'collections', 'annotations', 'votes', 'recherches', 'liens_courts'] as $champRequis) {
            if (! array_key_exists($champRequis, $data)) {
                $ajouter($champRequis, "Le champ {$champRequis} est requis.");
            }
        }

        if (isset($data['bibliotheque']) && (! is_string($data['bibliotheque']) || preg_match('/\A[a-z0-9][a-z0-9-]{1,31}\z/', $data['bibliotheque']) !== 1)) {
            $ajouter('bibliotheque', "L'identifiant de bibliothèque est invalide.");
        }

        if (isset($data['profil'])) {
            if (! is_array($data['profil'])) {
                $ajouter('profil', 'Le profil doit être un objet.');
            } else {
                if (! is_string($data['profil']['pseudo'] ?? null) || $data['profil']['pseudo'] === '') {
                    $ajouter('profil.pseudo', 'Le pseudo est invalide.');
                }
                if (! is_string($data['profil']['email'] ?? null) || ! filter_var($data['profil']['email'], FILTER_VALIDATE_EMAIL)) {
                    $ajouter('profil.email', "L'email est invalide.");
                }
            }
        }

        $this->validerMarquePages($data, $ajouter);
        $this->validerCollections($data, $ajouter);
        $this->validerAnnotations($data, $ajouter);

        return $erreurs;
    }

    /**
     * @param  array<mixed>  $data
     * @param  callable(?string, string): void  $ajouter
     */
    private function validerMarquePages(array $data, callable $ajouter): void
    {
        if (! isset($data['marque_pages'])) {
            return;
        }
        if (! is_array($data['marque_pages'])) {
            $ajouter('marque_pages', 'marque_pages doit être un tableau.');

            return;
        }

        foreach ($data['marque_pages'] as $i => $mp) {
            if (! is_array($mp)) {
                $ajouter("marque_pages[{$i}]", 'Entrée invalide.');

                continue;
            }
            if (! is_string($mp['bibliotheque'] ?? null) || preg_match('/\A[a-z0-9][a-z0-9-]{1,31}\z/', $mp['bibliotheque']) !== 1) {
                $ajouter("marque_pages[{$i}].bibliotheque", 'Bibliothèque invalide.');
            }
            $adr = $mp['adresse'] ?? null;
            $v = is_string($adr) ? $this->validateur->valider($adr) : ['valide' => false, 'niveau' => null];
            if (! $v['valide'] || $v['niveau'] !== 'page') {
                $ajouter("marque_pages[{$i}].adresse", 'Cette adresse est mal écrite.');
            }
        }
    }

    /**
     * @param  array<mixed>  $data
     * @param  callable(?string, string): void  $ajouter
     */
    private function validerCollections(array $data, callable $ajouter): void
    {
        if (! isset($data['collections'])) {
            return;
        }
        if (! is_array($data['collections'])) {
            $ajouter('collections', 'collections doit être un tableau.');

            return;
        }

        foreach ($data['collections'] as $i => $col) {
            if (! is_array($col)) {
                $ajouter("collections[{$i}]", 'Entrée invalide.');

                continue;
            }
            if (! is_string($col['nom'] ?? null) || $col['nom'] === '') {
                $ajouter("collections[{$i}].nom", 'Le nom de la collection est requis.');
            }
            if (! is_array($col['pages'] ?? null)) {
                $ajouter("collections[{$i}].pages", 'Les pages doivent être un tableau.');

                continue;
            }

            foreach ($col['pages'] as $j => $page) {
                if (! is_array($page)) {
                    $ajouter("collections[{$i}].pages[{$j}]", 'Entrée invalide.');

                    continue;
                }
                if (! is_int($page['position'] ?? null) || $page['position'] < 1) {
                    $ajouter("collections[{$i}].pages[{$j}].position", 'Position invalide.');
                }
                if (! is_string($page['bibliotheque'] ?? null) || preg_match('/\A[a-z0-9][a-z0-9-]{1,31}\z/', $page['bibliotheque']) !== 1) {
                    $ajouter("collections[{$i}].pages[{$j}].bibliotheque", 'Bibliothèque invalide.');
                }
                $adr = $page['adresse'] ?? null;
                $v = is_string($adr) ? $this->validateur->valider($adr) : ['valide' => false, 'niveau' => null];
                if (! $v['valide'] || $v['niveau'] !== 'page') {
                    $ajouter("collections[{$i}].pages[{$j}].adresse", 'Cette adresse est mal écrite.');
                }
            }
        }
    }

    /**
     * @param  array<mixed>  $data
     * @param  callable(?string, string): void  $ajouter
     */
    private function validerAnnotations(array $data, callable $ajouter): void
    {
        if (! isset($data['annotations'])) {
            return;
        }
        if (! is_array($data['annotations'])) {
            $ajouter('annotations', 'annotations doit être un tableau.');

            return;
        }

        foreach ($data['annotations'] as $i => $ann) {
            if (! is_array($ann)) {
                $ajouter("annotations[{$i}]", 'Entrée invalide.');

                continue;
            }
            if (! is_string($ann['bibliotheque'] ?? null) || preg_match('/\A[a-z0-9][a-z0-9-]{1,31}\z/', $ann['bibliotheque']) !== 1) {
                $ajouter("annotations[{$i}].bibliotheque", 'Bibliothèque invalide.');
            }
            $adr = $ann['adresse'] ?? null;
            $v = is_string($adr) ? $this->validateur->valider($adr) : ['valide' => false, 'niveau' => null];
            if (! $v['valide'] || $v['niveau'] !== 'page') {
                $ajouter("annotations[{$i}].adresse", 'Cette adresse est mal écrite.');
            }
            if (! is_string($ann['contenu'] ?? null) || $ann['contenu'] === '' || mb_strlen($ann['contenu']) > 2000) {
                $ajouter("annotations[{$i}].contenu", 'Contenu invalide.');
            }
        }
    }
}
