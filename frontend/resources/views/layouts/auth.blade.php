<!DOCTYPE html>
<html lang="pt-BR" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light dark">
    <title>@yield('title', 'Acesso - Vulnix')</title>
    <script>
        (function () {
            const t = localStorage.getItem('vulnix-theme');
            document.documentElement.dataset.theme = t === 'dark' ? 'dark' : 'light';
        })();
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body.vx-auth-body {
            min-height: 100vh;
            background: var(--vx-bg-main);
            color: var(--vx-text);
            overflow: hidden;
        }

        .vx-auth-titlebar {
            position: fixed;
            inset: 0 0 auto 0;
            z-index: 20;
            height: var(--ax-titlebar-height);
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #1d1e22;
            border-bottom: 1px solid #30323a;
            -webkit-app-region: drag;
            user-select: none;
        }

        .vx-auth-brand {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding-left: 12px;
            color: #fff;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.01em;
            text-transform: uppercase;
        }

        .vx-auth-brand img {
            width: 21px;
            height: 21px;
            object-fit: contain;
        }

        .vx-auth-window {
            height: 100%;
            display: inline-flex;
            align-items: center;
            -webkit-app-region: no-drag;
        }

        .vx-auth-shell {
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: calc(var(--ax-titlebar-height) + 32px) 20px 32px;
        }

        .vx-auth-frame {
            width: min(920px, 100%);
            display: grid;
            grid-template-columns: minmax(0, 0.9fr) minmax(360px, 440px);
            gap: 28px;
            align-items: center;
        }

        .vx-auth-intro {
            min-width: 0;
        }

        .vx-auth-logo {
            width: 54px;
            height: 54px;
            object-fit: contain;
            margin-bottom: 18px;
        }

        .vx-auth-kicker {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            min-height: 28px;
            padding: 4px 8px;
            border: 1px solid var(--vx-border);
            border-radius: 4px;
            background: var(--vx-bg-card);
            color: var(--vx-text-muted);
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
        }

        .vx-auth-intro h1 {
            margin: 16px 0 8px;
            color: var(--vx-text);
            font-size: clamp(30px, 5vw, 52px);
            line-height: 1;
            font-weight: 800;
            letter-spacing: 0;
        }

        .vx-auth-intro p {
            max-width: 460px;
            margin: 0;
            color: var(--vx-text-dim);
            font-size: 15px;
            line-height: 1.6;
        }

        .vx-auth-card {
            width: 100%;
            border: 1px solid var(--vx-border);
            border-radius: 4px;
            background: var(--vx-bg-card);
            box-shadow: var(--vx-surface-shadow-strong);
            padding: 20px;
        }

        .vx-auth-card h2 {
            margin: 0 0 6px;
            color: var(--vx-text);
            font-size: 21px;
            line-height: 1.2;
            font-weight: 800;
            letter-spacing: 0;
        }

        .vx-auth-card-subtitle {
            margin: 0 0 20px;
            color: var(--vx-text-muted);
            font-size: 13px;
            line-height: 1.5;
        }

        .vx-auth-alert {
            display: flex;
            gap: 9px;
            margin-bottom: 16px;
            padding: 10px 12px;
            border-radius: 4px;
            border: 1px solid var(--sev-critical-soft);
            background: var(--sev-critical-soft);
            color: var(--sev-critical-text);
            font-size: 12px;
            font-weight: 700;
        }

        .vx-auth-field {
            display: grid;
            gap: 6px;
            margin-bottom: 14px;
        }

        .vx-auth-field label,
        .vx-auth-check {
            color: var(--vx-text-dim);
            font-size: 12px;
            font-weight: 800;
        }

        .vx-auth-field input {
            width: 100%;
            min-height: 38px;
            border: 1px solid var(--vx-border);
            border-radius: 4px;
            background: var(--vx-bg);
            color: var(--vx-text);
            padding: 8px 10px;
            font: inherit;
            outline: none;
            transition: border-color var(--ax-transition), box-shadow var(--ax-transition);
        }

        .vx-auth-field input:focus {
            border-color: var(--vx-primary);
            box-shadow: var(--shadow-focus);
        }

        .vx-auth-error,
        .vx-auth-help {
            margin: 0;
            color: var(--vx-text-muted);
            font-size: 11px;
            line-height: 1.4;
        }

        .vx-auth-error {
            color: var(--sev-critical-text);
            font-weight: 700;
        }

        .vx-auth-check {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin: 2px 0 18px;
            cursor: pointer;
        }

        .vx-auth-check input {
            width: 15px;
            height: 15px;
            accent-color: var(--vx-primary);
        }

        .vx-auth-submit {
            width: 100%;
            min-height: 40px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            border: 0;
            border-radius: 4px;
            background: var(--vx-brand-purple);
            color: #fff;
            cursor: pointer;
            font: inherit;
            font-size: 13px;
            font-weight: 800;
            transition: background var(--ax-transition), transform var(--ax-transition);
        }

        .vx-auth-submit:hover {
            background: var(--vx-brand-purple-hover);
        }

        .vx-auth-submit:active {
            transform: translateY(1px);
        }

        @media (max-width: 760px) {
            .vx-auth-frame {
                grid-template-columns: 1fr;
                gap: 18px;
            }

            .vx-auth-intro h1 {
                font-size: 34px;
            }

            .vx-auth-intro p {
                font-size: 14px;
            }
        }

        @media (max-width: 520px) {
            body.vx-auth-body {
                overflow: auto;
            }

            .vx-auth-shell {
                place-items: start center;
                padding-inline: 12px;
            }

            .vx-auth-card {
                padding: 18px;
            }
        }
    </style>
</head>
<body class="vx-auth-body">
    <div class="vx-auth-titlebar" role="banner">
        <div class="vx-auth-brand">
            <img src="{{ Vite::asset('resources/images/logo.png') }}" alt="" aria-hidden="true">
            <span>Vulnix</span>
        </div>

        <div class="vx-auth-window" aria-label="Controles da janela">
            <button type="button" class="ax-wc"
                    data-window-action="minimize"
                    data-window-action-url="{{ route('native.window.minimize') }}"
                    title="Minimizar" aria-label="Minimizar janela">
                <i class="bi bi-dash" aria-hidden="true"></i>
            </button>
            <button type="button" class="ax-wc"
                    data-window-action="maximize"
                    data-window-action-url="{{ route('native.window.maximize') }}"
                    title="Maximizar" aria-label="Maximizar janela">
                <i class="bi bi-square" aria-hidden="true"></i>
            </button>
            <button type="button" class="ax-wc ax-wc-close"
                    data-window-action="close"
                    data-window-action-url="{{ route('native.window.close') }}"
                    title="Fechar" aria-label="Fechar janela">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>
    </div>

    <main class="vx-auth-shell">
        <div class="vx-auth-frame">
            <section class="vx-auth-intro" aria-labelledby="vx-auth-title">
                <img src="{{ Vite::asset('resources/images/logo.png') }}" alt="" class="vx-auth-logo" aria-hidden="true">
                <span class="vx-auth-kicker">
                    <i class="bi bi-shield-lock" aria-hidden="true"></i>
                    Console restrito
                </span>
                <h1 id="vx-auth-title">@yield('heading')</h1>
                <p>@yield('subheading')</p>
            </section>

            <section class="vx-auth-card" aria-label="@yield('card-label', 'Autenticacao')">
                @yield('content')
            </section>
        </div>
    </main>

    <script>
        (function () {
            const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            document.querySelectorAll('[data-window-action]').forEach(btn => {
                btn.addEventListener('click', async () => {
                    const url = btn.dataset.windowActionUrl;
                    const action = btn.dataset.windowAction;
                    if (!url) return;
                    try {
                        await fetch(url, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                        });
                        if (action === 'close') window.close();
                    } catch {
                        if (action === 'close') window.close();
                    }
                });
            });
        })();
    </script>
</body>
</html>
