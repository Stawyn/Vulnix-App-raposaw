---
id: frontend-laravel
title: Frontend Laravel
sidebar_label: "🎨 Frontend Laravel"
sidebar_position: 5
slug: /dev/frontend-laravel
---

# Frontend Laravel

<span class="badge-dev">Para Desenvolvedores</span>

O frontend do Vulnix é uma aplicação Laravel 11 com Livewire para reatividade e Chart.js para gráficos.

---

## Stack Frontend

| Tecnologia | Versão | Função |
|-----------|--------|--------|
| Laravel | 11 | Framework PHP + roteamento |
| PHP | 8.4 | Linguagem |
| Laravel Octane | 2.17 | Worker de alta performance (FrankenPHP) |
| Livewire | 3.x | Componentes reativos sem JS manual |
| Chart.js | 4.x | Gráficos do dashboard |
| Vite | 5.x | Bundler + HMR |
| Alpine.js | 3.x | Reatividade leve |

---

## Estrutura de Views

```
frontend/resources/
├── views/
│   ├── layouts/
│   │   └── app.blade.php          ← Layout base
│   ├── livewire/
│   │   ├── dashboard.blade.php    ← Dashboard principal
│   │   ├── discovery-index.blade.php ← Tela de Discovery
│   │   ├── scan-list.blade.php    ← Lista de scans
│   │   └── target-list.blade.php  ← Lista de targets
│   └── welcome.blade.php          ← Redirect para dashboard
├── css/
│   └── app.css                    ← Estilos globais
└── js/
    └── app.js                     ← Inicialização JS
```

---

## Componentes Livewire

### Dashboard

```php
// app/Livewire/Dashboard.php
class Dashboard extends Component
{
    // Atualiza a cada 5 segundos via wire:poll.5s
    public function render()
    {
        return view('livewire.dashboard', [
            'scans' => Scan::latest()->take(10)->get(),
            'vulnStats' => $this->getVulnStats(),
        ]);
    }
}
```

**Template:**
```html
<!-- resources/views/livewire/dashboard.blade.php -->
<div wire:poll.5s="$refresh">
    <!-- SEMPRE um root element único -->
    
    <canvas id="vulnChart"></canvas>
    
    @foreach($scans as $scan)
        <div>{{ $scan->status }}</div>
    @endforeach
</div>
```

:::warning Root Element Único
Cada componente Livewire **DEVE ter exatamente um elemento raiz** (`<div>`).  
Múltiplos elementos causam `MultipleRootElementsDetectedException`.
:::

---

## Gráficos (Chart.js)

O Chart.js é instanciado globalmente em `app.js` e re-criado nos eventos do Livewire:

```javascript
// resources/js/app.js
import Chart from 'chart.js/auto';

window.Chart = Chart;

// Re-cria gráfico após navegação Livewire
document.addEventListener('livewire:navigated', () => {
    initCharts();
});

function initCharts() {
    const canvas = document.getElementById('vulnChart');
    
    // Destrói instância anterior (evita erro "Canvas já em uso")
    if (canvas._chartInstance) {
        canvas._chartInstance.destroy();
    }
    
    canvas._chartInstance = new Chart(canvas, {
        type: 'doughnut',
        data: { /* dados do servidor */ },
    });
}
```

:::tip Erro "Canvas já em uso"
Se aparecer o erro `Canvas is already in use`, o gráfico não foi destruído antes de ser recriado.  
A solução é sempre destruir a instância anterior via `.destroy()` antes de criar uma nova.
:::

---

## Rotas Web

```php
// routes/web.php
Route::get('/', fn() => redirect('/dashboard'));
Route::get('/dashboard', Dashboard::class);
Route::get('/targets', TargetList::class);
Route::get('/scans', ScanList::class);
Route::get('/discovery', DiscoveryIndex::class);
```

---

## Vite Configuration

O Vite está configurado para Windows + Docker (usePolling):

```javascript
// vite.config.js
export default defineConfig({
    plugins: [laravel({ input: ['resources/css/app.css', 'resources/js/app.js'] })],
    server: {
        host: '0.0.0.0',
        port: 5173,
        watch: {
            usePolling: true,     // necessário no Windows
            interval: 500,
            ignored: ['**/vendor/**', '**/node_modules/**', '**/storage/**'],
        },
    },
});
```

---

## Variáveis de Ambiente Laravel

```ini
# frontend/.env

APP_NAME=Vulnix
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost

# Backend API
VULNIX_API_URL=http://127.0.0.1:8001

# NativePHP
NATIVEPHP_APP_ID=com.vulnix.app
NATIVEPHP_UPDATER_ENABLED=false

# Octane (FrankenPHP)
FRANKENPHP_WORKER_ENABLED=0  # 0 em dev para evitar cache de views
```

---

## Comunicação com o Backend

O Laravel faz chamadas HTTP para o FastAPI usando o cliente HTTP do Laravel:

```php
// Exemplo em um Controller ou Livewire
use Illuminate\Support\Facades\Http;

$response = Http::post(
    config('vulnix.api_url') . '/api/v1/scans/' . $scanId . '/run'
);

if ($response->successful()) {
    // Scan enfileirado
}
```

---

## Adicionando uma Nova Tela

1. Crie um componente Livewire:
```bash
# Usando PHP portátil do projeto
.build\tools\php\php.exe artisan make:livewire MinhaNovaView
```

2. Adicione a rota em `routes/web.php`:
```php
Route::get('/minha-view', MinhaNovaView::class);
```

3. Adicione ao menu em `resources/views/layouts/app.blade.php`.

4. Lembre do root element único no template!
