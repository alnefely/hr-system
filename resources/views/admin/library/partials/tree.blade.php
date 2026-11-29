{{-- شجرة الفولدرات (recursive) — $tree مجمّعة بـ parent_id ('' = الجذر) --}}
@php $children = $tree->get((string) ($parentId ?? ''), collect()); @endphp

@if ($children->isNotEmpty())
    <ul class="lib-tree">
        @foreach ($children as $node)
            <li>
                <a href="{{ route('admin.library.index', ['folder' => $node->id]) }}" class="{{ $current?->id === $node->id ? 'active' : '' }}" title="{{ $node->name }}">
                    <i class="fa-solid {{ in_array($node->id, $openIds, true) ? 'fa-folder-open' : 'fa-folder' }}" style="color: {{ $node->color ?: 'var(--bs-warning)' }}"></i>
                    <span>{{ $node->name }}</span>
                </a>
                {{-- الفولدرات بتتفتح على طريق الفولدر الحالي بس، عشان الشجرة ماتطولش --}}
                @if (in_array($node->id, $openIds, true))
                    @include('admin.library.partials.tree', ['parentId' => $node->id])
                @endif
            </li>
        @endforeach
    </ul>
@endif
