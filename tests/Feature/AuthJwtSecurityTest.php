<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthJwtSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $keysDir = storage_path('keys');
        if (!is_dir($keysDir)) {
            mkdir($keysDir, 0775, true);
        }
        if (!file_exists("$keysDir/private.key") || !file_exists("$keysDir/public.key")) {
            $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($res, $privateKey);
            $details = openssl_pkey_get_details($res);
            file_put_contents("$keysDir/private.key", $privateKey);
            file_put_contents("$keysDir/public.key", $details['key']);
        }
    }

    public function test_register_blocks_admin_role_injection(): void
    {
        $this->postJson('/api/v1/users/register', [
            'name'                  => 'Evil User',
            'email'                 => 'evil@velo.com',
            'password'              => 'Password123!',
            'password_confirmation' => 'Password123!',
            'role'                  => 'admin',
        ])->assertStatus(422);
    }

    public function test_full_auth_jwks_refresh_and_revocation_flow(): void
    {
        $this->postJson('/api/v1/users/register', [
            'name'                  => 'Ana Silva',
            'email'                 => 'ana-test@velo.com',
            'password'              => 'Password123!',
            'password_confirmation' => 'Password123!',
            'role'                  => 'passenger',
        ])->assertStatus(201);

        $login = $this->postJson('/api/v1/auth/login', [
            'email'    => 'ana-test@velo.com',
            'password' => 'Password123!',
        ])->assertStatus(200);

        $accessToken = $login->json('access_token');
        $refreshToken = $login->json('refresh_token');
        $this->assertNotEmpty($accessToken);
        $this->assertNotEmpty($refreshToken);

        // JWKS endpoint
        $this->getJson('/api/v1/auth/certs')
            ->assertStatus(200)
            ->assertJsonPath('keys.0.alg', 'RS256')
            ->assertJsonPath('keys.0.kty', 'RSA');

        // /me and /auth/verify work with valid token
        $this->withHeader('Authorization', "Bearer {$accessToken}")
            ->getJson('/api/v1/me')
            ->assertStatus(200)
            ->assertJsonPath('user.email', 'ana-test@velo.com');

        $this->withHeader('Authorization', "Bearer {$accessToken}")
            ->getJson('/api/v1/auth/verify')
            ->assertStatus(200)
            ->assertJsonPath('valid', true);

        // Refresh rotation invalidates old refresh token
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $refreshToken])
            ->assertStatus(200)
            ->assertJsonStructure(['access_token', 'refresh_token']);

        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $refreshToken])
            ->assertStatus(401);

        // Logout blacklists JTI immediately
        $this->withHeader('Authorization', "Bearer {$accessToken}")
            ->postJson('/api/v1/auth/logout')
            ->assertStatus(200);

        $this->withHeader('Authorization', "Bearer {$accessToken}")
            ->getJson('/api/v1/auth/verify')
            ->assertStatus(401);
    }
}
