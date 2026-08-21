@php
    $covClass = function (string $key) use ($showsCoverage, $dataCoverage) {
        if (!$showsCoverage) {
            return '';
        }
        $state = $dataCoverage[$key] ?? 'missing';
        return app(\App\Services\Scans\ScanDisplayService::class)->coverageCssClass($state);
    };
    $covTitle = function (string $key) use ($showsCoverage, $dataCoverage) {
        if (!$showsCoverage) {
            return '';
        }
        return match ($dataCoverage[$key] ?? 'missing') {
            'ok' => 'Dado real do scan disponível',
            'unsupported' => 'Este motor não reporta este dado',
            default => 'Dado esperado mas não preenchido',
        };
    };
@endphp
