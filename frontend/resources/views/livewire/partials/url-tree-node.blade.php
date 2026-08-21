{{-- Recursive URL tree node renderer
     Expected vars:
        $node  : array{name, children, isLeaf, url, method}
        $depth : int (indentation level, root=0)
--}}
@php
    $hasChildren = !empty($node['children']);
    $startOpen = $depth === 0;
@endphp

<div x-data="{ open: {{ $startOpen ? 'true' : 'false' }} }" class="owasp-tree-node">
    <div class="owasp-tree-row"
         style="padding-left: {{ 10 + $depth * 18 }}px;"
         @if($hasChildren) @click="open = !open" role="button" aria-expanded="open ? 'true' : 'false'" @endif>

        @if($hasChildren)
            <i class="bi bi-chevron-right owasp-tree-chevron" :class="{ 'rotated': open }"></i>
        @else
            <span class="owasp-tree-spacer"></span>
        @endif

        @if($node['isLeaf'] && !$hasChildren)
            <i class="bi bi-file-earmark-code owasp-tree-icon leaf"></i>
        @elseif($node['isLeaf'])
            <i class="bi bi-folder2-open owasp-tree-icon leaf-folder"></i>
        @else
            <i class="bi bi-folder-fill owasp-tree-icon folder"></i>
        @endif

        <span class="owasp-tree-name" title="{{ $node['url'] ?? $node['name'] }}">{{ $node['name'] }}</span>

        @if($node['isLeaf'] && $node['method'])
            <span class="owasp-tree-method method-{{ strtolower($node['method']) }}">{{ $node['method'] }}</span>
        @endif

        @if($hasChildren)
            <span class="owasp-tree-count">{{ count($node['children']) }}</span>
        @endif
    </div>

    @if($hasChildren)
        <div x-show="open" x-cloak>
            @foreach($node['children'] as $childKey => $child)
                @include('livewire.partials.url-tree-node', ['node' => $child, 'depth' => $depth + 1])
            @endforeach
        </div>
    @endif
</div>

