<?php

namespace Database\Seeders;

use App\Infrastructure\Persistence\Eloquent\Driver;
use App\Infrastructure\Persistence\Eloquent\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'admin@velo.com'],
            [
                'name'              => 'Admin Velo',
                'password'          => Hash::make('Password123!'),
                'role'              => 'admin',
                'phone'             => '+5511999990000',
                'documentsApproved' => true,
            ]
        );

        $driver = User::firstOrCreate(
            ['email' => 'driver@velo.com'],
            [
                'name'              => 'Carlos Motorista',
                'password'          => Hash::make('Password123!'),
                'role'              => 'driver',
                'phone'             => '+5511999991111',
                'documentsApproved' => true,
            ]
        );

        Driver::firstOrCreate(
            ['id' => (string) $driver->id],
            ['status' => 'pending']
        );

        User::firstOrCreate(
            ['email' => 'passenger@velo.com'],
            [
                'name'              => 'Ana Passageira',
                'password'          => Hash::make('Password123!'),
                'role'              => 'passenger',
                'phone'             => '+5511999992222',
                'documentsApproved' => true,
            ]
        );
    }
}
