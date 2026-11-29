@props([
    'accountAgeInDays',
    'createdAt',
])

@php($accountAgeInYears = $accountAgeInDays === null ? null : (int) floor($accountAgeInDays / 365))

<section aria-labelledby="account-age-heading" @class([
    'relative isolate overflow-hidden rounded-2xl border p-5 backdrop-blur-lg transition-all duration-500 sm:p-6',
    'border-white/10 bg-slate-950/60 shadow-xl shadow-black/20' => $accountAgeInYears === null || $accountAgeInYears < 1,
    'border-amber-200/25 bg-gradient-to-br from-amber-300/10 via-slate-950/85 to-slate-950/70 shadow-xl shadow-amber-950/15' => $accountAgeInYears >= 1 && $accountAgeInYears < 3,
    'border-amber-300/35 bg-gradient-to-br from-amber-300/20 via-slate-950/85 to-slate-950/75 shadow-xl shadow-amber-900/20' => $accountAgeInYears >= 3 && $accountAgeInYears < 5,
    'border-amber-200/45 bg-gradient-to-br from-amber-200/25 via-amber-950/20 to-slate-950/80 shadow-2xl shadow-amber-700/20 ring-1 ring-amber-200/10' => $accountAgeInYears >= 5 && $accountAgeInYears < 10,
    'border-amber-300/35 bg-gradient-to-br from-amber-400/10 via-amber-950/30 to-slate-950/85 shadow-2xl shadow-amber-700/15 ring-1 ring-amber-300/10' => $accountAgeInYears >= 10,
])>
    <div
        aria-hidden="true"
        @class([
            'pointer-events-none absolute -right-8 -top-10 rounded-full blur-3xl transition-all duration-500',
            'hidden' => $accountAgeInYears === null || $accountAgeInYears < 1,
            'size-40 bg-amber-300/10' => $accountAgeInYears >= 1 && $accountAgeInYears < 3,
            'size-48 bg-amber-300/20' => $accountAgeInYears >= 3 && $accountAgeInYears < 5,
            'size-56 bg-amber-200/25' => $accountAgeInYears >= 5 && $accountAgeInYears < 10,
            'size-64 bg-amber-300/12' => $accountAgeInYears >= 10,
        ])
    ></div>
    @if ($accountAgeInYears >= 5)
        <div
            aria-hidden="true"
            @class([
                'pointer-events-none absolute z-0 rounded-full bg-[radial-gradient(circle,rgba(251,191,36,0.14)_0%,rgba(251,191,36,0.04)_48%,transparent_75%)]',
                '-left-20 -top-12 size-80' => $accountAgeInYears < 10,
                '-left-28 -top-20 size-96' => $accountAgeInYears >= 10,
            ])
        ></div>
        <svg
            aria-hidden="true"
            @class([
                'pointer-events-none absolute z-0',
                '-left-20 -top-12 size-80 text-amber-200/15 opacity-75' => $accountAgeInYears < 10,
                '-left-28 -top-20 size-96 text-amber-100/20 opacity-90' => $accountAgeInYears >= 10,
            ])
            viewBox="0 0 320 320"
            fill="none"
        >
            <g transform="translate(160 160)" fill="currentColor" opacity="0.38">
                <path d="M-8 -28C-13 -67 -17 -119 0 -154C17 -119 13 -67 8 -28C6 -17 -6 -17 -8 -28Z" />
                <path d="M-8 -28C-13 -67 -17 -119 0 -154C17 -119 13 -67 8 -28C6 -17 -6 -17 -8 -28Z" transform="rotate(45)" />
                <path d="M-8 -28C-13 -67 -17 -119 0 -154C17 -119 13 -67 8 -28C6 -17 -6 -17 -8 -28Z" transform="rotate(90)" />
                <path d="M-8 -28C-13 -67 -17 -119 0 -154C17 -119 13 -67 8 -28C6 -17 -6 -17 -8 -28Z" transform="rotate(135)" />
                <path d="M-8 -28C-13 -67 -17 -119 0 -154C17 -119 13 -67 8 -28C6 -17 -6 -17 -8 -28Z" transform="rotate(180)" />
                <path d="M-8 -28C-13 -67 -17 -119 0 -154C17 -119 13 -67 8 -28C6 -17 -6 -17 -8 -28Z" transform="rotate(225)" />
                <path d="M-8 -28C-13 -67 -17 -119 0 -154C17 -119 13 -67 8 -28C6 -17 -6 -17 -8 -28Z" transform="rotate(270)" />
                <path d="M-8 -28C-13 -67 -17 -119 0 -154C17 -119 13 -67 8 -28C6 -17 -6 -17 -8 -28Z" transform="rotate(315)" />
            </g>
            @if ($accountAgeInYears >= 10)
                <g transform="translate(160 160)" fill="currentColor" opacity="0.22">
                    <path d="M-4 -36C-7 -72 -10 -112 0 -146C10 -112 7 -72 4 -36C3 -27 -3 -27 -4 -36Z" transform="rotate(22.5)" />
                    <path d="M-4 -36C-7 -72 -10 -112 0 -146C10 -112 7 -72 4 -36C3 -27 -3 -27 -4 -36Z" transform="rotate(67.5)" />
                    <path d="M-4 -36C-7 -72 -10 -112 0 -146C10 -112 7 -72 4 -36C3 -27 -3 -27 -4 -36Z" transform="rotate(112.5)" />
                    <path d="M-4 -36C-7 -72 -10 -112 0 -146C10 -112 7 -72 4 -36C3 -27 -3 -27 -4 -36Z" transform="rotate(157.5)" />
                    <path d="M-4 -36C-7 -72 -10 -112 0 -146C10 -112 7 -72 4 -36C3 -27 -3 -27 -4 -36Z" transform="rotate(202.5)" />
                    <path d="M-4 -36C-7 -72 -10 -112 0 -146C10 -112 7 -72 4 -36C3 -27 -3 -27 -4 -36Z" transform="rotate(247.5)" />
                    <path d="M-4 -36C-7 -72 -10 -112 0 -146C10 -112 7 -72 4 -36C3 -27 -3 -27 -4 -36Z" transform="rotate(292.5)" />
                    <path d="M-4 -36C-7 -72 -10 -112 0 -146C10 -112 7 -72 4 -36C3 -27 -3 -27 -4 -36Z" transform="rotate(337.5)" />
                </g>
            @endif
        </svg>
    @endif
    <div class="relative z-10">
        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-amber-200/80">
            Player milestone
        </p>
        <h2 id="account-age-heading" class="mt-1 text-lg font-bold text-white">Account age</h2>
        @if ($accountAgeInDays !== null)
            <div class="mt-5 flex items-end gap-3">
                <span class="text-5xl font-black leading-none tracking-tight text-gray-100 tabular-nums">{{ number_format($accountAgeInDays) }}</span>
                <span class="pb-1 text-sm font-semibold text-amber-100/80">days<br>on the server</span>
            </div>
            <p class="mt-4 text-xs text-gray-300">
                Since {{ $createdAt->format('F j, Y') }}
                <span class="text-amber-100/80">({{ $createdAt->diffForHumans() }})</span>
            </p>
        @else
            <p class="mt-5 text-sm text-gray-300">Account age not recorded.</p>
        @endif
    </div>
</section>
