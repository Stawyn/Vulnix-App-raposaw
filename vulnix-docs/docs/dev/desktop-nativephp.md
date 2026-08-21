---
id: desktop-nativephp
title: Desktop NativePHP
sidebar_label: "🖥️ Desktop NativePHP"
sidebar_position: 6
slug: /dev/desktop-nativephp
---

# Desktop com NativePHP/Electron

<span class="badge-dev">Para Desenvolvedores</span>

O Vulnix usa NativePHP Desktop para transformar o painel Laravel em uma aplicação desktop nativa.

---

## Por Que NativePHP?

| Alternativa | Prós | Contras |
|-------------|------|---------|
| **NativePHP** ✅ | Nativo para Laravel, Electron por baixo, comandos de build | Ainda em evolução |
| Electron manual | Muito flexível | Reescrever tudo em JS, abandona Laravel |
| Tauri | Muito leve | Requer Rust, abandona PHP |
| NW.js | Simples | Sem integração Laravel |

---

## Como Funciona

```
[vulnix.exe (Electron)]
  → detecta Laravel app no pacote
  → inicia PHP/Octane internamente
  → abre WebView apontando para http://127.0.0.1:8000
  → roda NativeAppServiceProvider.php no boot
```

---

## NativeAppServiceProvider

Este é o arquivo mais importante do desktop. Ele roda quando o app inicia:

```php
// app/Providers/NativeAppServiceProvider.php

class NativeAppServiceProvider extends NativeAppServiceProviderBase
{
    public function boot(): void
    {
        // 1. Iniciar o backend Python
        $backendPath = $this->findBackend();
        
        ChildProcess::start([$backendPath], 'vulnix-api', [
            'PYTHONUNBUFFERED' => '1',
        ]);

        // 2. Abrir a janela desktop
        Window::open()
            ->title('Vulnix')
            ->width(1280)
            ->height(800)
            ->minWidth(900)
            ->minHeight(600);
    }
    
    private function findBackend(): string
    {
        // Procura vulnix-api.exe relativo ao app empacotado
        $candidates = [
            base_path('../../vulnix-api/vulnix-api.exe'),
            base_path('../vulnix-api.exe'),
        ];
        
        foreach ($candidates as $path) {
            if (file_exists($path)) return $path;
        }
        
        throw new \RuntimeException('vulnix-api.exe não encontrado');
    }
}
```

---

## Configuração (nativephp.php)

```php
// config/nativephp.php
return [
    'app_id' => 'com.vulnix.app',
    'app_version' => '1.0.0',
    'app_author' => 'Vulnix Team',
    
    // Janela principal
    'window' => [
        'title' => 'Vulnix',
        'width' => 1280,
        'height' => 800,
    ],
    
    // Auto-update (desabilitado por ora)
    'updater' => [
        'enabled' => false,
    ],
];
```

---

## Fluxo de Inicialização Desktop

```
vulnix.exe inicia
    │
    ├─ Electron verifica configuração
    ├─ PHP/Octane inicia (servidor interno)
    ├─ NativeAppServiceProvider::boot() roda
    │   ├─ ChildProcess::start(vulnix-api.exe)
    │   └─ Window::open() → abre WebView
    │
    └─ Usuário vê o painel em ~3-5 segundos
```

---

## Build da Janela Desktop

O NativePHP usa o `native:build` do Artisan para empacotar:

```batch
# Chamado automaticamente pela opção 4 do vulnix.bat
.build\tools\php\php.exe artisan native:build win
```

Isso gera:
```
frontend/nativephp/electron/dist/
├── Vulnix-1.0.0-portable.zip   ← Distribua este
└── win-unpacked/
    ├── vulnix.exe
    └── resources/
```

---

## INSECURE BUILD

O NativePHP pode mostrar o aviso:

```
⚠️  INSECURE BUILD: os arquivos PHP estão expostos no pacote
```

**Isso não impede o app de funcionar.** É um aviso de que o código-fonte PHP está acessível para alguém com acesso técnico ao arquivo do app.

**Para remover:** Use o Bifrost (secure app bundle):

```batch
cd frontend

..\..\..\.build\tools\php\php.exe artisan bifrost:login
..\..\..\.build\tools\php\php.exe artisan bifrost:init
..\..\..\.build\tools\php\php.exe artisan bifrost:download-bundle
```

Quando existir `build/__nativephp_app_bundle/`, o NativePHP usa esse bundle seguro.

---

## Patch do BuildCommand.php

O Vulnix tem um patch aplicado automaticamente durante o build:

**Problema:** O PowerShell salva arquivos PHP com BOM UTF-8, causando:
```
Fatal error: Namespace declaration statement has to be the very first statement
```

**Solução:** O script canônico `Patch-NativeElectronBuilder.ps1` em `scripts/lib/` reescreve o arquivo sem BOM.

Verificar se o patch foi aplicado:
```powershell
Select-String -Path "vendor\nativephp\desktop\src\Drivers\Electron\Commands\BuildCommand.php" -Pattern "Falha ao"
# Deve retornar 2 linhas
```

---

## Adicionando Funcionalidades Nativas

O NativePHP oferece facades para recursos do sistema:

```php
use Native\Desktop\Facades\{Menu, Tray, Notification, Dialog};

// Menu da bandeja do sistema
Tray::create(asset('img/icon.png'))
    ->label('Vulnix')
    ->menu([
        Menu::item('Abrir Vulnix')->click(fn() => Window::open()),
        Menu::item('Sair')->click(fn() => App::quit()),
    ]);

// Notificação nativa do Windows
Notification::title('Scan Concluído')
    ->message('3 vulnerabilidades encontradas')
    ->send();
```
