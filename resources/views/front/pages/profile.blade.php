@extends('front.layouts.root-layout')

@section('title', ($player->alias ?: 'Player').' - Project City Build')
@section('meta_title', ($player->alias ?: 'Player').' - Project City Build')
@section('meta_description', 'View '.$player->alias.'’s public Project City Build player profile, badges, stats, and server activity.')

@section('body')
    <x-navbar />

    <main class="relative isolate min-h-screen overflow-hidden bg-form-canvas text-white">
        <div
            aria-hidden="true"
            class="pointer-events-none absolute inset-0 -z-10 bg-cover bg-center bg-fixed opacity-45"
            style="background-image: url('{{ Vite::asset('resources/images/bg_profile.webp') }}')"
        ></div>
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-b from-slate-950/65 via-slate-950/85 to-form-canvas"></div>
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-br from-amber-500/10 via-transparent to-cyan-500/10"></div>

        <div class="mx-auto max-w-7xl space-y-6 px-4 pb-14 pt-24 sm:px-6 lg:px-8 lg:pt-28">
            <header class="overflow-hidden rounded-3xl border border-white/15 bg-slate-950/60 shadow-2xl shadow-black/30 backdrop-blur-lg">
                <div class="h-1 bg-gradient-to-r from-amber-300 via-orange-400 to-amber-700"></div>
                <div class="grid gap-6 p-5 sm:grid-cols-[128px_minmax(0,1fr)] sm:items-center sm:p-8">
                    <div class="flex size-28 items-center justify-center overflow-hidden rounded-2xl border border-white/15 bg-white/5 shadow-inner sm:size-32">
                        <img
                            src="https://minotar.net/helm/{{ $player->uuid }}/100.png"
                            alt="Minecraft face avatar for {{ $player->alias }}"
                            class="max-h-full max-w-full object-contain"
                        >
                    </div>

                    <div class="min-w-0">
                        <h1 class="mt-3 break-words text-3xl font-black tracking-tight text-white sm:text-4xl">
                            {{ $player->alias ?: 'Name unavailable' }}
                        </h1>
                        <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gray-300">
                            @if ($player->nickname && $player->nickname !== $player->alias)
                                <span>Also known as <span class="font-medium text-white">{{ $player->nickname }}</span></span>
                            @endif
                        </div>
                        <ul class="mt-4 flex flex-wrap gap-2" aria-label="Player roles">
                            @forelse ($roles as $role)
                                <li class="rounded-full border border-amber-300/25 bg-amber-300/10 px-3 py-1 text-xs font-semibold text-amber-100">
                                    {{ $role->alias ?? \Illuminate\Support\Str::title($role->name) }}
                                </li>
                            @empty
                                <li class="rounded-full border border-white/15 bg-white/5 px-3 py-1 text-xs font-medium text-gray-300">Guest</li>
                            @endforelse
                        </ul>
                        <p class="mt-4 max-w-full break-all rounded-lg border border-white/10 bg-black/20 px-3 py-2 font-mono text-xs text-gray-300 sm:inline-block">
                            <span class="mr-2 font-sans font-semibold uppercase tracking-wider text-gray-500">UUID</span>{{ $player->uuid }}
                        </p>
                    </div>
                </div>
            </header>

            <div class="grid min-w-0 grid-cols-1 gap-6 lg:grid-cols-[minmax(16rem,0.8fr)_minmax(0,1.8fr)]">
                <aside class="min-w-0 space-y-6">
                    <section aria-labelledby="account-age-heading" class="relative isolate overflow-hidden rounded-2xl border border-amber-200/30 bg-gradient-to-br from-amber-300/15 via-slate-950/85 to-slate-950/70 p-5 shadow-xl shadow-amber-950/20 backdrop-blur-lg sm:p-6">
                        <div aria-hidden="true" class="absolute -right-8 -top-10 size-40 rounded-full bg-amber-300/15 blur-3xl"></div>
                        <div class="relative">
                            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-amber-200/80">Player milestone</p>
                            <h2 id="account-age-heading" class="mt-1 text-lg font-bold text-white">Account age</h2>
                            @if ($accountAgeInDays !== null)
                                <div class="mt-5 flex items-end gap-3">
                                    <span class="text-6xl font-black leading-none tracking-tight text-amber-100 tabular-nums">{{ number_format($accountAgeInDays) }}</span>
                                    <span class="pb-1 text-sm font-semibold text-amber-100/80">days<br>on the server</span>
                                </div>
                                <p class="mt-4 text-xs text-gray-300">
                                    Since {{ $player->created_at->format('F j, Y') }}
                                    <span class="text-amber-100/80">({{ $player->created_at->diffForHumans() }})</span>
                                </p>
                            @else
                                <p class="mt-5 text-sm text-gray-300">Account age not recorded.</p>
                            @endif
                        </div>
                    </section>

                    <section class="rounded-2xl border border-white/10 bg-slate-950/60 p-5 shadow-xl shadow-black/20 backdrop-blur-lg sm:p-6">
                        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-amber-200/80">Recent activity</p>
                        <h2 class="mt-1 text-lg font-bold text-white">Last connected</h2>
                        <dl class="mt-4">
                            <div class="flex items-center justify-between gap-4 py-3 text-sm">
                                <dt class="text-gray-400">Date</dt>
                                <dd class="text-right font-medium text-gray-100">
                                    @if ($player->last_connected_at)
                                        <time datetime="{{ $player->last_connected_at->toIso8601String() }}">{{ $player->last_connected_at->format('M j, Y') }}</time>
                                        <span class="block text-xs font-normal text-gray-400">({{ $player->last_connected_at->diffForHumans() }})</span>
                                    @else
                                        Not recorded
                                    @endif
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section aria-labelledby="skin-preview-heading" class="rounded-2xl border border-white/10 bg-slate-950/60 p-5 shadow-xl shadow-black/20 backdrop-blur-lg sm:p-6">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-amber-200/80">Player model</p>
                            <h2 id="skin-preview-heading" class="mt-1 text-lg font-bold text-white">Skin preview</h2>
                        </div>

                        <div
                            data-player-skin-viewer
                            data-skin-url="https://minotar.net/skin/{{ $player->uuid }}"
                            class="relative mt-4 h-72 overflow-hidden rounded-xl border border-white/10 bg-gradient-to-b from-amber-300/10 via-slate-900/30 to-slate-950/80 sm:h-80"
                        >
                            <div aria-hidden="true" class="pointer-events-none absolute inset-0 bg-gradient-to-b from-transparent via-transparent to-slate-950/30"></div>
                            <img
                                data-player-skin-fallback
                                src="https://minotar.net/body/{{ $player->uuid }}/160.png"
                                alt="Static skin preview for {{ $player->alias }}"
                                class="hidden absolute inset-0 z-10 size-full object-contain p-8"
                            >
                            <canvas
                                data-player-skin-canvas
                                role="img"
                                aria-label="Interactive 3D skin preview for {{ $player->alias }}"
                                aria-describedby="skin-preview-instructions"
                                class="relative z-10 block size-full cursor-grab touch-none active:cursor-grabbing"
                            ></canvas>
                            <p data-player-skin-status aria-live="polite" class="absolute inset-x-3 bottom-3 z-20 rounded-full border border-white/10 bg-slate-950/75 px-3 py-2 text-center text-xs text-gray-300 backdrop-blur">
                                Loading 3D preview…
                            </p>
                        </div>
                        <p id="skin-preview-instructions" class="mt-3 text-center text-xs text-gray-400">Drag or swipe the model to rotate it.</p>
                    </section>
                </aside>

                <div class="min-w-0 space-y-6">
                    <section class="rounded-2xl border border-white/10 bg-slate-950/60 p-5 shadow-xl shadow-black/20 backdrop-blur-lg sm:p-6">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-amber-200/80">Collection</p>
                                <h2 class="mt-1 text-lg font-bold text-white">Badges</h2>
                            </div>
                            <span class="flex size-10 items-center justify-center rounded-xl border border-amber-200/20 bg-amber-200/10 text-sm font-bold text-amber-100">
                                {{ $badges->count() }}
                            </span>
                        </div>

                        @if ($badges->isNotEmpty())
                            <ul class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-5">
                                @foreach ($badges as $badge)
                                    <li class="relative flex aspect-square flex-col items-center justify-center gap-3 overflow-hidden rounded-xl border border-amber-200/15 p-3 text-center transition-colors hover:border-amber-200/30 hover:bg-white/10">
                                        @if ($badge->unicode_icon)
                                            <span aria-hidden="true" class="absolute right-3 top-3 flex size-7 items-center justify-center rounded-full border border-white/10 bg-slate-950/70 text-sm text-amber-100">
                                                {{ $badge->unicode_icon }}
                                            </span>
                                        @endif
                                        <svg
                                            xmlns="http://www.w3.org/2000/svg"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.5"
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            class="icon icon-tabler icons-tabler-outline icon-tabler-award size-14 text-gray-200 sm:size-16"
                                            aria-hidden="true"
                                        >
                                            <path d="M6 9a6 6 0 1 0 12 0a6 6 0 1 0 -12 0" />
                                            <path d="M12 15l3.4 5.89l1.598 -3.233l3.598 .232l-3.4 -5.889" />
                                            <path d="M6.802 12l-3.4 5.89l3.598 -.233l1.598 3.232l3.4 -5.889" />
                                        </svg>
                                        <span class="line-clamp-2 text-xs font-semibold leading-4 text-gray-100">{{ $badge->display_name }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="mt-5 rounded-xl border border-dashed border-white/15 px-4 py-5 text-sm text-gray-400">
                                No public badges yet.
                            </p>
                        @endif
                    </section>

                    <section aria-labelledby="player-stats-heading" class="rounded-2xl border border-white/10 bg-slate-950/60 p-5 shadow-xl shadow-black/20 backdrop-blur-lg sm:p-6">
                        <div class="mb-5">
                            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-amber-200/80">Time well spent</p>
                            <h2 id="player-stats-heading" class="mt-1 text-lg font-bold text-white">Player stats</h2>
                        </div>
                        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            @foreach ([
                                ['label' => 'Total sessions', 'value' => $playerStats['sessions'], 'icon' => 'calendar'],
                                ['label' => 'Play time', 'value' => $playerStats['playTime'], 'icon' => 'clock-hour-4'],
                                ['label' => 'AFK time', 'value' => $playerStats['afkTime'], 'icon' => 'coffee'],
                                ['label' => 'Player kills', 'value' => $playerStats['playerKills'], 'icon' => 'swords'],
                                ['label' => 'Mob kills', 'value' => $playerStats['mobKills'], 'icon' => 'ghost-2'],
                                ['label' => 'Deaths', 'value' => $playerStats['deaths'], 'icon' => 'skull'],
                                ['label' => 'Blocks placed', 'value' => $playerStats['blocksPlaced'], 'icon' => 'box'],
                                ['label' => 'Blocks destroyed', 'value' => $playerStats['blocksDestroyed'], 'icon' => 'hammer'],
                                ['label' => 'Blocks travelled', 'value' => $playerStats['blocksTravelled'], 'icon' => 'route'],
                            ] as $stat)
                                <div class="min-w-0 rounded-xl border border-white/10 bg-white/5 p-3 sm:p-4">
                                    <div class="flex items-start justify-between gap-2">
                                        <dt class="text-xs leading-5 text-gray-400">{{ $stat['label'] }}</dt>
                                        <span aria-hidden="true" class="flex size-8 shrink-0 items-center justify-center rounded-lg border border-amber-200/10 bg-amber-200/5 text-amber-100/80">
                                            <svg
                                                xmlns="http://www.w3.org/2000/svg"
                                                viewBox="0 0 24 24"
                                                fill="none"
                                                stroke="currentColor"
                                                stroke-width="2"
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                class="icon icon-tabler icons-tabler-outline icon-tabler-{{ $stat['icon'] }} size-5"
                                            >
                                                <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                                @switch ($stat['icon'])
                                                    @case('calendar')
                                                        <path d="M4 7a2 2 0 0 1 2 -2h12a2 2 0 0 1 2 2v12a2 2 0 0 1 -2 2h-12a2 2 0 0 1 -2 -2v-12" />
                                                        <path d="M16 3v4" />
                                                        <path d="M8 3v4" />
                                                        <path d="M4 11h16" />
                                                        @break
                                                    @case('clock-hour-4')
                                                        <path d="M3 12a9 9 0 1 0 18 0a9 9 0 1 0 -18 0" />
                                                        <path d="M12 12l3 2" />
                                                        <path d="M12 7v5" />
                                                        @break
                                                    @case('coffee')
                                                        <path d="M3 14c.83 .642 2.077 1.017 3.5 1c1.423 .017 2.67 -.358 3.5 -1c.83 -.642 2.077 -1.017 3.5 -1c1.423 -.017 2.67 .358 3.5 1" />
                                                        <path d="M8 3a2.4 2.4 0 0 0 -1 2a2.4 2.4 0 0 0 1 2" />
                                                        <path d="M12 3a2.4 2.4 0 0 0 -1 2a2.4 2.4 0 0 0 1 2" />
                                                        <path d="M3 10h14v5a6 6 0 0 1 -6 6h-2a6 6 0 0 1 -6 -6v-5" />
                                                        <path d="M16.746 16.726a3 3 0 1 0 .252 -5.555" />
                                                        @break
                                                    @case('swords')
                                                        <path d="M21 3v5l-11 9l-4 4l-3 -3l4 -4l9 -11l5 0" />
                                                        <path d="M5 13l6 6" />
                                                        <path d="M14.32 17.32l3.68 3.68l3 -3l-3.365 -3.365" />
                                                        <path d="M10 5.5l-2 -2.5h-5v5l3 2.5" />
                                                        @break
                                                    @case('ghost-2')
                                                        <path d="M10 9h.01" />
                                                        <path d="M14 9h.01" />
                                                        <path d="M12 3a7 7 0 0 1 7 7v1l1 0a2 2 0 1 1 0 4l-1 0v3l2 3h-10a6 6 0 0 1 -6 -5.775l0 -.226l-1 0a2 2 0 0 1 0 -4l1 0v-1a7 7 0 0 1 7 -7l0 .001" />
                                                        <path d="M11 14h2a1 1 0 0 0 -2 0" />
                                                        @break
                                                    @case('skull')
                                                        <path d="M12 4c4.418 0 8 3.358 8 7.5c0 1.901 -.755 3.637 -2 4.96l0 2.54a1 1 0 0 1 -1 1h-10a1 1 0 0 1 -1 -1v-2.54c-1.245 -1.322 -2 -3.058 -2 -4.96c0 -4.142 3.582 -7.5 8 -7.5" />
                                                        <path d="M10 17v3" />
                                                        <path d="M14 17v3" />
                                                        <path d="M8 11a1 1 0 1 0 2 0a1 1 0 1 0 -2 0" />
                                                        <path d="M14 11a1 1 0 1 0 2 0a1 1 0 1 0 -2 0" />
                                                        @break
                                                    @case('box')
                                                        <path d="M12 3l8 4.5l0 9l-8 4.5l-8 -4.5l0 -9l8 -4.5" />
                                                        <path d="M12 12l8 -4.5" />
                                                        <path d="M12 12l0 9" />
                                                        <path d="M12 12l-8 -4.5" />
                                                        @break
                                                    @case('hammer')
                                                        <path d="M11.414 10l-7.383 7.418a2.091 2.091 0 0 0 0 2.967a2.11 2.11 0 0 0 2.976 0l7.407 -7.385" />
                                                        <path d="M18.121 15.293l2.586 -2.586a1 1 0 0 0 0 -1.414l-7.586 -7.586a1 1 0 0 0 -1.414 0l-2.586 2.586a1 1 0 0 0 0 1.414l7.586 7.586a1 1 0 0 0 1.414 0" />
                                                        @break
                                                    @case('route')
                                                        <path d="M3 19a2 2 0 1 0 4 0a2 2 0 0 0 -4 0" />
                                                        <path d="M19 7a2 2 0 1 0 0 -4a2 2 0 0 0 0 4" />
                                                        <path d="M11 19h5.5a3.5 3.5 0 0 0 0 -7h-8a3.5 3.5 0 0 1 0 -7h4.5" />
                                                        @break
                                                @endswitch
                                            </svg>
                                        </span>
                                    </div>
                                    <dd class="mt-1 break-words text-lg font-bold tabular-nums text-white sm:text-xl">{{ $stat['value'] }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </section>

                    <section aria-labelledby="sessions-heading" class="min-w-0 rounded-2xl border border-white/10 bg-slate-950/60 p-5 shadow-xl shadow-black/20 backdrop-blur-lg sm:p-6">
                        <div class="flex flex-wrap items-end justify-between gap-4 border-b border-white/10 pb-5">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-amber-200/80">A year in blocks</p>
                                <h2 id="sessions-heading" class="mt-1 text-lg font-bold text-white">Session activity</h2>
                                <p class="mt-1 text-sm text-gray-400">Connection activity by day</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <span
                                    class="rounded-full px-3 py-1.5 text-xs font-medium text-gray-200"
                                    aria-label="{{ $activeDayCount }} {{ \Illuminate\Support\Str::plural('day', $activeDayCount) }} with recorded sessions in the past year"
                                >
                                    Past year
                                </span>
                                <span class="text-xs text-gray-400">
                                    {{ number_format($activeDayCount) }} {{ \Illuminate\Support\Str::plural('day', $activeDayCount) }}
                                </span>
                            </div>
                        </div>

                        <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
                            <p class="text-sm text-gray-200">
                                <span class="font-semibold text-white">{{ now()->format('F, Y') }}</span>
                                <span class="ml-1 text-xs text-gray-400">Last 12 months</span>
                            </p>
                            <div class="rounded-lg border border-white/10 bg-white/5 p-1 text-xs">
                                <span class="block rounded-md bg-amber-400 px-3 py-1 font-semibold text-slate-950">Year</span>
                            </div>
                        </div>

                        <div data-session-activity-scroll class="mt-4 overflow-x-auto pb-3" role="group" aria-label="Connection activity for the past year">
                            <div class="flex min-w-max gap-1">
                                <div class="grid grid-rows-7 gap-1 pt-5 pr-2 text-[10px] leading-3 text-gray-400" aria-hidden="true">
                                    <span>Mon</span>
                                    <span></span>
                                    <span>Wed</span>
                                    <span></span>
                                    <span>Fri</span>
                                    <span></span>
                                    <span></span>
                                </div>

                                @foreach ($activityWeeks as $week)
                                    <div class="flex flex-col gap-1">
                                        <span class="h-4 text-[10px] leading-3 text-gray-400">{{ $week['monthLabel'] }}</span>
                                        @foreach ($week['days'] as $day)
                                            @if ($day['isInRange'])
                                                <span
                                                    @class([
                                                        'size-3 rounded-[3px] border border-white/10 transition-colors',
                                                        'bg-amber-400 hover:bg-amber-300' => $day['isActive'],
                                                        'bg-white/10 hover:bg-white/20' => ! $day['isActive'],
                                                    ])
                                                    title="{{ $day['label'] }}{{ $day['isActive'] ? ' - Connected' : '' }}"
                                                    aria-label="{{ $day['label'] }}{{ $day['isActive'] ? ', connected' : ', no connection recorded' }}"
                                                    @if ($day['isActive']) data-session-active @endif
                                                ></span>
                                            @else
                                                <span class="size-3 rounded-[3px] border border-white/5 bg-black/20" aria-hidden="true"></span>
                                            @endif
                                        @endforeach
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-white/10 pt-4 text-[11px] text-gray-400">
                            <span>Only sessions at least 30 seconds long are counted.</span>
                            <span class="flex items-center gap-2" aria-label="Legend: no connection, connected">
                                <span>No session</span>
                                <span class="size-3 rounded-[3px] bg-white/10" aria-hidden="true"></span>
                                <span class="size-3 rounded-[3px] bg-amber-400" aria-hidden="true"></span>
                                <span>Connected</span>
                            </span>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </main>

    <x-front::footer />
@endsection
