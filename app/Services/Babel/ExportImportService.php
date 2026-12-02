<?php

namespace App\Services\Babel;

use App\Models\User;
use Babel\Moteur\Moteur;

class ExportImportService
{
    public function __construct(
        private readonly ExportCompteService $exportService,
        private readonly ValidateurImportService $validateurImport,
        private readonly ImportCompteService $importService,
    ) {}

    /**
     * @return array{payload: array<string, mixed>, nom_fichier: string}
     */
    public function exporter(User $user, Moteur $moteur): array
    {
        return $this->exportService->exporter($user, $moteur);
    }

    /**
     * @param  array<mixed>  $data
     * @return list<array{code: string, champ: string|null, message: string}>
     */
    public function validerImport(array $data): array
    {
        return $this->validateurImport->valider($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{importes: array{marque_pages: int, collections: int, annotations: int}, fusionnes: int, a_convertir: int}
     */
    public function importer(User $user, array $data, Moteur $moteur): array
    {
        return $this->importService->importer($user, $data, $moteur);
    }

    /**
     * @return array{a_convertir: int, derniere_tentative_le: string|null}
     */
    public function etatImport(User $user): array
    {
        return $this->importService->etatImport($user);
    }
}
