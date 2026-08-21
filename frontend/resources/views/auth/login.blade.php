@extends('layouts.auth')

@section('title', 'Entrar - Vulnix')
@section('heading', 'Entrar no Vulnix')
@section('subheading', 'Acesso protegido ao console de vulnerabilidades, evidencias e relatorios.')
@section('card-label', 'Login')

@section('content')
    <h2>Sessao segura</h2>
    <p class="vx-auth-card-subtitle">Use o acesso padrao local: admin / admin.</p>

    @if ($errors->any())
        <div class="vx-auth-alert" role="alert">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <form method="POST" action="{{ route('auth.login.store') }}" novalidate>
        @csrf

        <div class="vx-auth-field">
            <label for="login">Usuario</label>
            <input id="login" type="text" name="login" value="{{ old('login', 'admin') }}"
                   autocomplete="username" required autofocus>
            @error('login')
                <p class="vx-auth-error">{{ $message }}</p>
            @enderror
        </div>

        <div class="vx-auth-field">
            <label for="password">Senha</label>
            <input id="password" type="password" name="password"
                   autocomplete="current-password" required>
            @error('password')
                <p class="vx-auth-error">{{ $message }}</p>
            @enderror
        </div>

        <label class="vx-auth-check">
            <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
            <span>Manter sessao neste computador</span>
        </label>

        <button type="submit" class="vx-auth-submit">
            <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>
            Entrar
        </button>
    </form>
@endsection
