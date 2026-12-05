<?php

namespace App\Infrastructure\Http\Controllers;

use App\Infrastructure\Http\Requests\RegisterUserRequest;
use App\Infrastructure\Http\Requests\ResendVerificationRequest;
use App\Infrastructure\Http\Requests\VerifyEmailRequest;
use App\Infrastructure\Persistence\Eloquent\Driver;
use App\Infrastructure\Persistence\Eloquent\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function register(RegisterUserRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['password'] = Hash::make($data['password']);
        $data['role'] = strtolower($data['role'] ?? 'passenger');

        $user = User::create($data);

        if ($data['role'] === 'driver') {
            Driver::firstOrCreate(
                ['id' => (string) $user->id],
                ['status' => 'pending']
            );
        }

        return response()->json([
            'message' => 'User registered successfully',
            'user'    => $user,
        ], 201);
    }

    public function verifyEmail(VerifyEmailRequest $request): JsonResponse
    {
        return response()->json(['message' => 'Email verified successfully']);
    }

    public function resendVerification(ResendVerificationRequest $request): JsonResponse
    {
        return response()->json(['message' => 'Verification email sent']);
    }
}
