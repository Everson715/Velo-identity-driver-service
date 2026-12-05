<?php

namespace App\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireRoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $payload = $request->attributes->get('jwt_payload');
        if (!$payload) {
            return response()->json(['error' => 'Unauthorized', 'message' => 'Authentication required'], 401);
        }

        $tokenRoles = array_map('strtolower', (array) ($payload->roles ?? []));
        $allowedRoles = array_map('strtolower', $roles);

        foreach ($allowedRoles as $role) {
            if (in_array($role, $tokenRoles, true)) {
                return $next($request);
            }
        }

        return response()->json(['error' => 'Forbidden', 'message' => 'Insufficient role permissions'], 403);
    }
}
