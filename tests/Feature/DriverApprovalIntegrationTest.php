<?php

namespace Tests\Feature;

use App\Domain\Repositories\DriverRepositoryInterface;
use App\Infrastructure\Persistence\Eloquent\Driver as DriverEloquentModel;
use App\Infrastructure\Persistence\Eloquent\User;
use App\Infrastructure\Security\JwtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DriverApprovalIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $adminToken;
    private string $passengerToken;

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

        $jwtService = app(JwtService::class);

        $admin = User::create([
            'name'     => 'Admin Test',
            'email'    => 'admin-test@velo.com',
            'password' => Hash::make('Password123!'),
            'role'     => 'admin',
        ]);
        $passenger = User::create([
            'name'     => 'Passenger Test',
            'email'    => 'pax-test@velo.com',
            'password' => Hash::make('Password123!'),
            'role'     => 'passenger',
        ]);

        $this->adminToken = $jwtService->issueToken($admin)['access_token'];
        $this->passengerToken = $jwtService->issueToken($passenger)['access_token'];
    }

    public function test_driver_approval_requires_auth_and_admin_role(): void
    {
        $driverId = 'driver-rbac-123';
        DriverEloquentModel::create(['id' => $driverId, 'status' => 'pending']);

        $this->postJson("/api/v1/drivers/{$driverId}/approve")->assertStatus(401);

        $this->withHeader('Authorization', "Bearer {$this->passengerToken}")
            ->postJson("/api/v1/drivers/{$driverId}/approve")
            ->assertStatus(403);
    }

    public function test_driver_approval_success(): void
    {
        $driverId = 'driver-123';

        DriverEloquentModel::create([
            'id'                   => $driverId,
            'status'               => 'pending',
            'document_verified_at' => null,
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$this->adminToken}")
            ->postJson("/api/v1/drivers/{$driverId}/approve");

        $response->assertStatus(200)
            ->assertJson(['message' => 'Driver successfully approved']);

        $this->assertDatabaseHas('drivers', [
            'id'     => $driverId,
            'status' => 'approved',
        ]);

        $driver = DriverEloquentModel::find($driverId);
        $this->assertNotNull($driver->document_verified_at);
    }

    public function test_driver_approval_race_condition_returns_409(): void
    {
        $driverId = 'driver-conflict-123';

        DriverEloquentModel::create([
            'id'                   => $driverId,
            'status'               => 'pending',
            'document_verified_at' => null,
        ]);

        $repository = app(DriverRepositoryInterface::class);

        $firstUpdate = $repository->updateStatusSafe($driverId, 'pending', 'approved', [
            'document_verified_at' => now()->toDateTimeString(),
        ]);
        $this->assertNotNull($firstUpdate);
        $this->assertEquals('approved', $firstUpdate->status);

        $secondUpdate = $repository->updateStatusSafe($driverId, 'pending', 'approved', [
            'document_verified_at' => now()->toDateTimeString(),
        ]);
        $this->assertNull($secondUpdate);

        $response = $this->withHeader('Authorization', "Bearer {$this->adminToken}")
            ->postJson("/api/v1/drivers/{$driverId}/approve");
        $response->assertStatus(409);
    }

    public function test_driver_approval_non_existent_driver(): void
    {
        $response = $this->withHeader('Authorization', "Bearer {$this->adminToken}")
            ->postJson('/api/v1/drivers/non-existent-id/approve');
        $response->assertStatus(409);
    }
}
