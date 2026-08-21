<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureVulnixAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->shouldBypass($request)) {
            return $next($request);
        }

        if (!Auth::check()) {
            $user = \App\Models\User::ensureDefaultAdmin();
            if ($user) {
                Auth::login($user);
            }
        }

        if (!Auth::check()) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Autenticacao obrigatoria.'], 401)
                : redirect()->guest(route('auth.login'));
        }

        $user = Auth::user();
        if (method_exists($user, 'getAttribute') && $user->getAttribute('is_active') === false) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('auth.login')->withErrors([
                'login' => 'Este usuario foi desativado.',
            ]);
        }

        return $next($request);
    }

    private function shouldBypass(Request $request): bool
    {
        return $request->routeIs('auth.*')
            || $request->routeIs('native.window.*')
            || $request->is('build/*')
            || $request->is('vendor/*')
            || $request->is('favicon.ico')
            || $request->is('livewire/livewire.js')
            || $request->is('up');
    }
}
