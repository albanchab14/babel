<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Services\Babel\ExportImportService;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExportImportController extends Controller
{
    public function export(
        Request $request,
        Moteur $moteur,
        ExportImportService $service,
    ): JsonResponse {
        $resultat = $service->exporter($request->user(), $moteur);

        return response()->json($resultat['payload'], 200, [
            'Content-Disposition' => "attachment; filename=\"{$resultat['nom_fichier']}\"",
        ]);
    }

    public function import(
        Request $request,
        Moteur $moteur,
        ExportImportService $service,
    ): JsonResponse {
        if (strlen($request->getContent()) > 10485760) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_IMPORT',
                    'champ' => null,
                    'message' => "Le fichier d'import dépasse la taille maximale de 10 Mo.",
                ]],
            ], 422);
        }

        $data = $request->json()->all();
        $erreurs = $service->validerImport($data);

        if ($erreurs !== []) {
            return response()->json(['erreurs' => $erreurs], 422);
        }

        return response()->json(
            $service->importer($request->user(), $data, $moteur),
            202,
        );
    }

    public function etatImport(
        Request $request,
        ExportImportService $service,
    ): JsonResponse {
        return response()->json($service->etatImport($request->user()));
    }
}
