@props([
    'active' => false,
    'method' => 'pollAnalysis',
    'interval' => '5s',
])

@if($active)
    <div wire:poll.{{ $interval }}="{{ $method }}" aria-hidden="true"></div>
@endif
