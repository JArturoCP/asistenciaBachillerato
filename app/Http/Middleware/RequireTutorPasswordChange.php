<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RequireTutorPasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user?->isParent() || $request->routeIs('logout')) {
            return $next($request);
        }

        $fingerprint = $user->passwordFingerprint();
        $initial = $request->session()->get('tutor_initial_password');
        if ($initial !== null && $initial !== $fingerprint) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Vuelva a iniciar sesión con su contraseña actual.'], 401)
                : redirect()->route('login');
        }

        if ($request->routeIs('password.initial.*')) {
            return $next($request);
        }

        if ($request->session()->get('tutor_password_verified') === $fingerprint) {
            return $next($request);
        }

        if ($user->usesDefaultTutorPassword()) {
            $request->session()->put('tutor_initial_password', $fingerprint);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Debe cambiar la contraseña predeterminada para continuar.',
                    'redirect' => route('password.initial.show'),
                ], 423);
            }

            return redirect()->route('password.initial.show');
        }

        $request->session()->put('tutor_password_verified', $fingerprint);

        return $next($request);
    }
}
