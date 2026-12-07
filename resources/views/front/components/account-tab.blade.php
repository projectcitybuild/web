@props([
    'href',
    'active' => false,
])

<a
    href="{{ $href }}"
    @if ($active) aria-current="page" @endif
    @class([
        'flex min-h-10 items-center text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-400',
        'shrink-0 border-b-2 px-4 py-3',
        'border-amber-400 text-amber-200' => $active,
        'border-transparent text-gray-400 hover:border-white/20 hover:text-white' => ! $active,
    ])
>
    <span class="min-w-0">{{ $slot }}</span>
</a>
