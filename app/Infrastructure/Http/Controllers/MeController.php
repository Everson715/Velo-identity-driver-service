<?php

namespace App\Infrastructure\Http\Controllers;

use App\Infrastructure\Http\Requests\UpdatePasswordRequest;
use App\Infrastructure\Http\Requests\UpdateProfileRequest;
use App\Infrastructure\Http\Requests\UploadAvatarRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class MeController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->user()]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->fill($request->validated());
        $user->save();

        return response()->json([
            'message' => 'Profile updated successfully',
            'user'    => $user,
        ]);
    }

    public function avatar(UploadAvatarRequest $request): JsonResponse
    {
        return response()->json(['message' => 'Avatar uploaded successfully']);
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        if (!Hash::check($request->input('current_password'), $user->password)) {
            return response()->json(['error' => 'Invalid current password'], 422);
        }

        $user->password = Hash::make($request->input('password'));
        $user->save();

        return response()->json(['message' => 'Password updated successfully']);
    }

    public function sessions(Request $request): JsonResponse
    {
        $sessions = DB::table('refresh_tokens')
            ->where('user_id', $request->user()->id)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->select(['id', 'created_at', 'expires_at'])
            ->get();

        return response()->json(['sessions' => $sessions]);
    }

    public function revokeSession(Request $request, string $id): JsonResponse
    {
        $updated = DB::table('refresh_tokens')
            ->where('id', $id)
            ->where('user_id', $request->user()->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);

        if ($updated === 0) {
            return response()->json(['error' => 'Session not found'], 404);
        }

        return response()->json(['message' => 'Session revoked']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user) {
            $user->delete();
            return response()->json(['message' => 'Account deleted successfully']);
        }
        return response()->json(['message' => 'User not found'], 404);
    }
}
