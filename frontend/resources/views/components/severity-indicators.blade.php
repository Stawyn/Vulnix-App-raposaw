@props(['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => null])

<span {{ $attributes->class(['ax-sevs']) }}
      role="img"
      aria-label="{{ $critical }} críticos, {{ $high }} altos, {{ $medium }} médios, {{ $low }} baixos{{ $info !== null ? ', ' . $info . ' informativos' : '' }}"
>
    <span aria-hidden="true" class="ax-sev ax-sev-critical {{ (int)$critical === 0 ? 'zero' : '' }}">{{ (int)$critical }}</span>
    <span aria-hidden="true" class="ax-sev ax-sev-high {{ (int)$high === 0 ? 'zero' : '' }}">{{ (int)$high }}</span>
    <span aria-hidden="true" class="ax-sev ax-sev-medium {{ (int)$medium === 0 ? 'zero' : '' }}">{{ (int)$medium }}</span>
    <span aria-hidden="true" class="ax-sev ax-sev-low {{ (int)$low === 0 ? 'zero' : '' }}">{{ (int)$low }}</span>
    @if($info !== null)
        <span aria-hidden="true" class="ax-sev ax-sev-info {{ (int)$info === 0 ? 'zero' : '' }}">{{ (int)$info }}</span>
    @endif
</span>
