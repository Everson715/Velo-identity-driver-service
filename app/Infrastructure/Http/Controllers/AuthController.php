<?php

namespace App\Infrastructure\Http\Controllers;

use App\Infrastructure\Http\Requests\ForgotPasswordRequest;
use App\Infrastructure\Http\Requests\LoginRequest;
use App\Infrastructure\Http\Requests\RefreshTokenRequest;
use App\Infrastructure\Http\Requests\ResetPasswordRequest;
use App\Infrastructure\Persistence\Eloquent\User;
use App\Infrastructure\Security\JwtService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(private readonly JwtService $jwtService) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json(['error' => 'Unauthorized', 'message' => 'Invalid credentials'], 401);
        }

        $tokenData = $this->jwtService->issueToken($user);
        $refreshToken = $this->createRefreshToken((string) $user->id);

        return response()->json([
            'access_token'  => $tokenData['access_token'],
            'token_type'    => $tokenData['token_type'],
            'expires_in'    => $tokenData['expires_in'],
            'refresh_token' => $refreshToken,
            'user'          => $user,
        ]);
    }

    public function refresh(RefreshTokenRequest $request): JsonResponse
    {
        $hash = hash('sha256', (string) $request->input('refresh_token'));

        $stored = DB::table('refresh_tokens')
            ->where('token_hash', $hash)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();

        if (!$stored) {
            return response()->json(['error' => 'Unauthorized', 'message' => 'Invalid or expired refresh token'], 401);
        }

        $user = User::find($stored->user_id);
        if (!$user) {
            return response()->json(['error' => 'Unauthorized', 'message' => 'User not found'], 401);
        }

        // Rotação: revoga o refresh token atual e emite um novo par
        DB::table('refresh_tokens')
            ->where('id', $stored->id)
            ->update(['revoked_at' => now(), 'updated_at' => now()]);

        $tokenData = $this->jwtService->issueToken($user);
        $newRefreshToken = $this->createRefreshToken((string) $user->id);

        return response()->json([
            'access_token'  => $tokenData['access_token'],
            'token_type'    => $tokenData['token_type'],
            'expires_in'    => $tokenData['expires_in'],
            'refresh_token' => $newRefreshToken,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $payload = $request->attributes->get('jwt_payload');
        if ($payload && !empty($payload->jti) && !empty($payload->exp)) {
            $this->jwtService->revokeJti((string) $payload->jti, (int) $payload->exp);
        }

        $user = $request->user();
        if ($user) {
            DB::table('refresh_tokens')
                ->where('user_id', $user->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'updated_at' => now()]);
        }

        return response()->json(['message' => 'Logged out successfully']);
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        return response()->json(['message' => 'Password reset email sent']);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        return response()->json(['message' => 'Password reset successfully']);
    }

    public function verify(Request $request): JsonResponse
    {
        $token = $request->bearerToken();
        if (!$token) {
            return response()->json(['valid' => false, 'error' => 'Token not provided'], 401);
        }

        try {
            $decoded = $this->jwtService->verifyToken($token);

            return response()->json([
                'valid'   => true,
                'user_id' => $decoded->sub,
                'role'    => $decoded->role ?? ($decoded->roles[0] ?? null),
                'roles'   => $decoded->roles ?? [],
                'email'   => $decoded->email ?? null,
                'jti'     => $decoded->jti ?? null,
                'exp'     => $decoded->exp,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'valid' => false,
                'error' => 'Invalid, expired, or revoked token',
            ], 401);
        }
    }

    public function certs(): JsonResponse
    {
        return response()->json($this->jwtService->getJwks());
    }

    public function publicKey(): JsonResponse
    {
        return response()->json(['public_key' => $this->jwtService->getPublicKey()]);
    }

    private function createRefreshToken(string $userId): string
    {
        $plain = Str::random(64);
        DB::table('refresh_tokens')->insert([
            'id'         => (string) Str::uuid(),
            'user_id'    => $userId,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addDays(7),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $plain;
    }
}
