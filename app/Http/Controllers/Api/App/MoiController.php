<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

class MoiController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->formater($request->user()));
    }

    public function update(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $valide = $request->validate([
            'pseudo' => ['sometimes', 'string', 'min:1', 'max:30'],
            'email' => ['sometimes', 'string', 'email'],
            'mot_de_passe' => ['sometimes', 'string', 'min:8'],
            'mot_de_passe_actuel' => ['sometimes', 'string'],
        ]);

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

        return response()->json($this->formater($user));
    }

    public function destroy(Request $request): JsonResponse|Response
    {
        /** @var User $user */
        $user = $request->user();

        $valide = $request->validate([
            'mot_de_passe' => ['required', 'string'],
        ]);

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

    /**
     * @return array{id: string, pseudo: string, email: string, role: string, cree_le: string}
     */
    private function formater(User $user): array
    {
        return [
            'id' => (string) $user->id,
            'pseudo' => $user->pseudo,
            'email' => $user->email,
            'role' => $user->role,
            'cree_le' => $user->created_at->toIso8601String(),
        ];
    }
}
