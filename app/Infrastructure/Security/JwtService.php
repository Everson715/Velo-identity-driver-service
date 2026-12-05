<?php

namespace App\Infrastructure\Security;

use App\Infrastructure\Persistence\Eloquent\User;
use Exception;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

class JwtService
{
    private const KEY_ID = 'key-1';
    private const TTL_SECONDS = 3600;

    public function getPrivateKey(): string
    {
        $path = storage_path('keys/private.key');
        if (!file_exists($path)) {
            throw new RuntimeException('JWT private key not found.');
        }

        return (string) file_get_contents($path);
    }

    public function getPublicKey(): string
    {
        $path = storage_path('keys/public.key');
        if (!file_exists($path)) {
            throw new RuntimeException('JWT public key not found.');
        }

        return (string) file_get_contents($path);
    }

    public function getIssuer(): string
    {
        return (string) env('JWT_ISSUER', 'velo-identity');
    }

    public function getAudience(): string
    {
        return (string) env('JWT_AUDIENCE', 'velo-ecosystem');
    }

    public function issueToken(User $user): array
    {
        $issuedAt = time();
        $expirationTime = $issuedAt + self::TTL_SECONDS;
        $jti = (string) Str::uuid();
        $normalizedRole = strtolower((string) $user->role);

        $payload = [
            'iss'   => $this->getIssuer(),
            'sub'   => (string) $user->id,
            'aud'   => $this->getAudience(),
            'iat'   => $issuedAt,
            'exp'   => $expirationTime,
            'jti'   => $jti,
            'role'  => $normalizedRole,
            'roles' => [$normalizedRole],
            'email' => $user->email,
        ];

        $jwt = JWT::encode($payload, $this->getPrivateKey(), 'RS256', self::KEY_ID);

        return [
            'access_token' => $jwt,
            'token_type'   => 'bearer',
            'expires_in'   => self::TTL_SECONDS,
            'jti'          => $jti,
        ];
    }

    public function verifyToken(string $token): object
    {
        $decoded = JWT::decode($token, new Key($this->getPublicKey(), 'RS256'));

        if (($decoded->iss ?? null) !== $this->getIssuer()) {
            throw new Exception('Invalid token issuer.');
        }

        $aud = $decoded->aud ?? null;
        $expectedAud = $this->getAudience();
        $audValid = is_array($aud) ? in_array($expectedAud, $aud, true) : $aud === $expectedAud;
        if (!$audValid) {
            throw new Exception('Invalid token audience.');
        }

        if (!empty($decoded->jti) && $this->isRevoked((string) $decoded->jti)) {
            throw new Exception('Token has been revoked.');
        }

        return $decoded;
    }

    public function revokeJti(string $jti, int $exp): void
    {
        $ttl = max(1, $exp - time());
        Cache::put($this->blacklistKey($jti), true, $ttl);
    }

    public function isRevoked(string $jti): bool
    {
        return Cache::has($this->blacklistKey($jti));
    }

    public function getJwks(): array
    {
        $publicKeyString = $this->getPublicKey();
        $res = openssl_pkey_get_public($publicKeyString);
        if (!$res) {
            throw new RuntimeException('Invalid RSA public key.');
        }

        $details = openssl_pkey_get_details($res);
        $n = $this->base64UrlEncode($details['rsa']['n']);
        $e = $this->base64UrlEncode($details['rsa']['e']);

        return [
            'keys' => [
                [
                    'kty' => 'RSA',
                    'alg' => 'RS256',
                    'use' => 'sig',
                    'kid' => self::KEY_ID,
                    'n'   => $n,
                    'e'   => $e,
                ],
            ],
        ];
    }

    private function blacklistKey(string $jti): string
    {
        return "jwt_blacklist:{$jti}";
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
