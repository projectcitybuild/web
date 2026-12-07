@props([
    'href',
    'active' => false,
])

<a
    href="{{ $href }}"
    @if ($active) aria-current="page" @endif
    @class([
        'group flex min-h-10 items-center gap-2 rounded-xl px-3 py-2',
        'bg-amber-400/10 text-amber-200' => $active,
        'text-gray-300 hover:bg-white/5 hover:text-white' => ! $active,
    ])
>
    <span @class([
        'size-1.5 shrink-0 rounded-full transition-colors',
        'bg-amber-300' => $active,
        'bg-gray-700 group-hover:bg-gray-500' => ! $active,
    ]) aria-hidden="true"></span>
    <span class="min-w-0 flex items-center gap-2">{{ $slot }}</span>
</a>
