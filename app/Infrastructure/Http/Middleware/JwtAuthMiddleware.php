<?php

namespace App\Infrastructure\Http\Middleware;

use App\Infrastructure\Persistence\Eloquent\User;
use App\Infrastructure\Security\JwtService;
use Closure;
use Exception;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class JwtAuthMiddleware
{
    public function __construct(private readonly JwtService $jwtService) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (!$token) {
            return response()->json(['error' => 'Unauthorized', 'message' => 'Missing bearer token'], 401);
        }

        try {
            $payload = $this->jwtService->verifyToken($token);
        } catch (Exception $e) {
            return response()->json(['error' => 'Unauthorized', 'message' => 'Invalid or expired token'], 401);
        }

        $user = User::find($payload->sub ?? null);
        if (!$user) {
            return response()->json(['error' => 'Unauthorized', 'message' => 'User not found'], 401);
        }

        $request->attributes->set('jwt_payload', $payload);
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
