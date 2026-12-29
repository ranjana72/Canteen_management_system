<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * Checks if the logged-in user has the required role.
     * If not, redirect them to their correct dashboard.
     *
     * Usage in routes:  Route::middleware(['role:admin'])
     *                   Route::middleware(['role:student'])
     */
    public function handle(Request $request, Closure $next, string $role): Response
    {
        // If not logged in at all, return 401 for JSON or send to login page
        if (!auth()->check()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->route('login');
        }

        $userRole = auth()->user()->role;

        // If logged in but wrong role, return 403 for JSON or send to their own dashboard
        if ($userRole !== $role) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'You do not have permission to access this resource.'], 403);
            }

            if (in_array($userRole, ['admin', 'kitchen', 'student'], true)) {
                return redirect()->route($userRole . '.dashboard')
                                 ->with('error', 'You do not have permission to access that page.');
            }

            abort(403, 'You do not have permission to access that page.');
        }

        return $next($request);
    }
}