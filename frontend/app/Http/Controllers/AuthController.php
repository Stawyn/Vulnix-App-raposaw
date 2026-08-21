<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        $user = User::ensureDefaultAdmin();
        if ($user) {
            Auth::login($user);
        }
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request, AuditLogService $audit): RedirectResponse
    {
        User::ensureDefaultAdmin();

        $validated = $request->validate([
            'login' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string'],
        ]);

        $this->ensureIsNotRateLimited($request);

        $login = Str::lower(trim($validated['login']));
        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$login])
            ->orWhereRaw('LOWER(name) = ?', [$login])
            ->first();

        if ($user && $user->getAttribute('is_active') === false) {
            $audit->record(
                'auth',
                'users',
                $user->id,
                'login_blocked',
                'Tentativa de login em usuario desativado.',
                'warning',
            );

            throw ValidationException::withMessages([
                'login' => 'Este usuario foi desativado.',
            ]);
        }

        $attemptEmail = $user?->email ?? ($login === User::DEFAULT_LOGIN ? User::DEFAULT_EMAIL : $login);
        if (!Auth::attempt(['email' => $attemptEmail, 'password' => $validated['password']], $request->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey($request), 60);

            $audit->record(
                'auth',
                $user ? 'users' : null,
                $user?->id,
                'login_failed',
                'Falha de login para '.$login.' a partir de '.$request->ip().'.',
                'warning',
            );

            throw ValidationException::withMessages([
                'login' => 'Credenciais invalidas.',
            ]);
        }

        RateLimiter::clear($this->throttleKey($request));
        $request->session()->regenerate();

        /** @var User $authenticated */
        $authenticated = Auth::user();
        $authenticated->markLoggedIn();

        $audit->record(
            'auth',
            'users',
            $authenticated->id,
            'login',
            'Sessao iniciada.',
        );

        return redirect()->intended(route('dashboard'))->with('success', 'Sessao iniciada.');
    }

    public function logout(Request $request, AuditLogService $audit): RedirectResponse
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user) {
            $audit->record('auth', 'users', $user->id, 'logout', 'Sessao encerrada.');
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('auth.login')->with('success', 'Sessao encerrada.');
    }

    private function ensureIsNotRateLimited(Request $request): void
    {
        if (!RateLimiter::tooManyAttempts($this->throttleKey($request), 5)) {
            return;
        }

        $seconds = RateLimiter::availableIn($this->throttleKey($request));

        throw ValidationException::withMessages([
            'login' => 'Muitas tentativas. Tente novamente em '.$seconds.' segundos.',
        ]);
    }

    private function throttleKey(Request $request): string
    {
        return Str::transliterate(Str::lower((string) $request->input('login')).'|'.$request->ip());
    }
}
