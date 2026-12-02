<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\DestroyMoiRequest;
use App\Http\Requests\App\UpdateMoiRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

class MoiController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json((new UtilisateurResource($request->user()))->resolve($request));
    }

    public function update(UpdateMoiRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $valide = $request->validated();

        if (! array_key_exists('pseudo', $valide)
            && ! array_key_exists('email', $valide)
            && ! array_key_exists('mot_de_passe', $valide)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_PARAMETER',
                    'champ' => null,
                    'message' => 'Au moins un champ doit être modifié.',
                ]],
            ], 422);
        }

        $changementSensible = array_key_exists('email', $valide) || array_key_exists('mot_de_passe', $valide);

        if ($changementSensible) {
            if (! array_key_exists('mot_de_passe_actuel', $valide) || $valide['mot_de_passe_actuel'] === '') {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => 'mot_de_passe_actuel',
                        'message' => 'Le mot de passe actuel est obligatoire.',
                    ]],
                ], 422);
            }

            if (! Hash::check($valide['mot_de_passe_actuel'], $user->password)) {
                return response()->json([
                    'erreurs' => [[
                        'code' => 'ERR_INVALID_CREDENTIALS',
                        'champ' => null,
                        'message' => 'Mot de passe actuel incorrect.',
                    ]],
                ], 401);
            }
        }

        if (isset($valide['email']) && User::where('email', $valide['email'])->where('id', '!=', $user->id)->exists()) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_ALREADY_EXISTS',
                    'champ' => 'email',
                    'message' => 'Un compte utilise déjà cet email.',
                ]],
            ], 409);
        }

        if (isset($valide['pseudo']) && User::where('pseudo', $valide['pseudo'])->where('id', '!=', $user->id)->exists()) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_ALREADY_EXISTS',
                    'champ' => 'pseudo',
                    'message' => 'Ce pseudo est déjà utilisé.',
                ]],
            ], 409);
        }

        if (isset($valide['pseudo'])) {
            $user->pseudo = $valide['pseudo'];
        }
        if (isset($valide['email'])) {
            $user->email = $valide['email'];
        }
        if (isset($valide['mot_de_passe'])) {
            $user->password = $valide['mot_de_passe'];
        }

        $user->save();

        return response()->json((new UtilisateurResource($user))->resolve($request));
    }

    public function destroy(DestroyMoiRequest $request): JsonResponse|Response
    {
        /** @var User $user */
        $user = $request->user();

        $valide = $request->validated();

        if (! Hash::check($valide['mot_de_passe'], $user->password)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_CREDENTIALS',
                    'champ' => null,
                    'message' => 'Mot de passe incorrect.',
                ]],
            ], 401);
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->noContent();
    }
}
