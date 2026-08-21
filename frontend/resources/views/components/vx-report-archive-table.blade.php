@props([
    'reports',
    'showView' => true,
    'emptyHint' => null,
])

@php
    $links = app(\App\Services\Reports\ReportLinkService::class);
    $items = $reports instanceof \Illuminate\Support\Collection ? $reports : collect($reports);
@endphp

<div class="vx-report-archive">
    @if($items->isNotEmpty())
        <div class="ax-table-wrap vx-report-archive__table-wrap">
            <table class="ax-table vx-report-archive__table">
                <thead>
                    <tr>
                        <th>Relatório</th>
                        <th class="vx-report-archive__col-format">Formato</th>
                        <th class="vx-report-archive__col-date">Gerado em</th>
                        <th class="vx-report-archive__col-actions">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($items as $report)
                        @php
                            $filename = $links->archiveFilename($report);
                            $viewUrl = $showView ? $links->archiveViewUrl($report) : null;
                        @endphp
                        <tr wire:key="report-archive-{{ $report->id }}">
                            <td>
                                <div class="vx-report-archive__title">{{ $report->titulo }}</div>
                                <div class="vx-report-archive__filename mono" title="{{ $filename }}">{{ $filename }}</div>
                            </td>
                            <td class="vx-report-archive__format">{{ $links->formatLabel($report->formato) }}</td>
                            <td class="vx-report-archive__date">{{ $report->created_at?->format('d/m/Y H:i') ?? '—' }}</td>
                            <td class="vx-report-archive__actions">
                                <x-vx-report-actions
                                    :view-url="$viewUrl"
                                    :download-url="$links->archiveDownloadUrl($report)"
                                    layout="text"
                                    view-label="Ver"
                                    download-label="Baixar"
                                />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="vx-report-archive__empty">
            <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
            <p class="vx-report-archive__empty-title">Nenhum relatório arquivado ainda.</p>
            <p class="vx-report-archive__empty-hint">
                {{ $emptyHint ?? 'Use "Baixar" no topo da página para gerar e guardar um relatório HTML desta varredura.' }}
            </p>
        </div>
    @endif
</div>
