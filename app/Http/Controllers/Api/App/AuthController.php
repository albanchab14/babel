<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Reglage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function inscription(Request $request): JsonResponse
    {
        if (Reglage::find('inscriptions_ouvertes')?->valeur === '0') {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_REGISTRATION_CLOSED',
                    'champ' => null,
                    'message' => 'Les inscriptions sont fermées.',
                ]],
            ], 403);
        }

        $valide = $request->validate([
            'pseudo' => ['required', 'string', 'min:1', 'max:30'],
            'email' => ['required', 'string', 'email'],
            'mot_de_passe' => ['required', 'string', 'min:8'],
        ]);

        if (User::where('email', $valide['email'])->exists()) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_ALREADY_EXISTS',
                    'champ' => 'email',
                    'message' => 'Un compte utilise déjà cet email.',
                ]],
            ], 409);
        }

        if (User::where('pseudo', $valide['pseudo'])->exists()) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_ALREADY_EXISTS',
                    'champ' => 'pseudo',
                    'message' => 'Ce pseudo est déjà utilisé.',
                ]],
            ], 409);
        }

        $user = User::create([
            'pseudo' => $valide['pseudo'],
            'email' => $valide['email'],
            'password' => $valide['mot_de_passe'],
            'role' => 'membre',
        ]);

        $jeton = $user->createToken('session')->plainTextToken;

        return response()->json([
            'jeton' => $jeton,
            'type' => 'Bearer',
            'utilisateur' => $this->formaterUtilisateur($user),
        ], 201);
    }

    public function connexion(Request $request): JsonResponse
    {
        $valide = $request->validate([
            'email' => ['required', 'string'],
            'mot_de_passe' => ['required', 'string'],
        ]);

        $user = User::firstWhere('email', $valide['email']);

        if (! $user || ! Hash::check($valide['mot_de_passe'], $user->password)) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_INVALID_CREDENTIALS',
                    'champ' => null,
                    'message' => 'Email ou mot de passe incorrect.',
                ]],
            ], 401);
        }

        if ($user->estSuspendu()) {
            return response()->json([
                'erreurs' => [[
                    'code' => 'ERR_ACCOUNT_SUSPENDED',
                    'champ' => null,
                    'message' => 'Ce compte est suspendu.',
                ]],
            ], 403);
        }

        $user->forceFill(['derniere_connexion_le' => now()])->save();

        $jeton = $user->createToken('session')->plainTextToken;

        return response()->json([
            'jeton' => $jeton,
            'type' => 'Bearer',
            'utilisateur' => $this->formaterUtilisateur($user),
        ]);
    }

    public function deconnexion(Request $request): Response
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->noContent();
    }

    /**
     * @return array{id: string, pseudo: string, email: string, role: string, cree_le: string}
     */
    private function formaterUtilisateur(User $user): array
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
