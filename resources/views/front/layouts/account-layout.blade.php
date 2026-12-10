@extends('front.layouts.root-layout')

@section('body')
    <x-front::navbar />

    <main class="relative isolate overflow-hidden bg-gray-950 py-10 sm:py-14">
        <div aria-hidden="true" class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-[30rem] bg-gradient-to-b from-amber-400/5 via-cyan-500/[0.03] to-transparent"></div>
        <div aria-hidden="true" class="pointer-events-none absolute -right-32 top-12 -z-10 size-96 rounded-full bg-amber-500/5 blur-3xl"></div>

        <div class="mx-auto max-w-screen-2xl space-y-8 px-4 sm:px-8">
            <header class="flex flex-col gap-5 border-b border-white/10 pb-8">
                <div class="space-y-3">
                    <h1 class="font-display text-5xl leading-none text-white sm:text-6xl">
                        @yield('account_heading')
                    </h1>
                    @if('account_description')
                        <p class="max-w-2xl text-sm leading-6 text-gray-300 sm:text-base">
                            @yield('account_description')
                        </p>
                    @endif
                </div>
            </header>

            <nav aria-label="Account sections" class="flex gap-1 overflow-x-auto border-b border-white/10">
                <x-front::account-tab href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_PROFILE) }}" :active="request()->routeIs(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_PROFILE->value)">Overview</x-front::account-tab>
                <x-front::account-tab href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_DONATIONS) }}" :active="request()->routeIs(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_DONATIONS->value)">Donations</x-front::account-tab>
                <x-front::account-tab href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_RECORDS) }}" :active="request()->routeIs(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_RECORDS->value)">Records</x-front::account-tab>
                <x-front::account-tab href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS) }}" :active="request()->routeIs(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS->value.'*')">Settings</x-front::account-tab>
            </nav>

            <div @class([
                'grid gap-6 lg:items-start',
                'lg:grid-cols-[15rem_minmax(0,1fr)]' => request()->routeIs(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS->value.'*'),
            ])>
                @if (request()->routeIs(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS->value.'*'))
                    <aside>
                        <nav aria-label="Account settings" class="space-y-4 rounded-2xl border border-white/10 bg-gray-900/60 p-3 shadow-xl shadow-black/10 backdrop-blur">
                            <div>
                                <p class="px-3 pb-1 pt-1 text-[11px] font-bold uppercase tracking-[0.18em] text-gray-500">Profile</p>
                                <x-front::account-nav-link href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_USERNAME) }}" :active="request()->routeIs(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_USERNAME->value.'*')">Username</x-front::account-nav-link>
                            </div>
                            <div>
                                <p class="px-3 pb-1 pt-1 text-[11px] font-bold uppercase tracking-[0.18em] text-gray-500">Security</p>
                                <div class="grid grid-cols-2 gap-1 sm:grid-cols-3 lg:grid-cols-1">
                                    <x-front::account-nav-link href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_EMAIL) }}" :active="request()->routeIs(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_EMAIL->value.'*')">Email address</x-front::account-nav-link>
                                    <x-front::account-nav-link href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_PASSWORD) }}" :active="request()->routeIs(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_PASSWORD->value.'*')">Password</x-front::account-nav-link>
                                    <x-front::account-nav-link href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA) }}" :active="request()->routeIs(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA->value.'*')">
                                        <span class="flex min-w-0 items-center justify-between gap-2">
                                            <span>Two-factor auth</span>
                                            <span @class([
                                                'shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide',
                                                'bg-emerald-400/10 text-emerald-300' => Auth::user()->is_totp_enabled,
                                                'bg-white/5 text-gray-500' => ! Auth::user()->is_totp_enabled,
                                            ])>{{ Auth::user()->is_totp_enabled ? 'On' : 'Off' }}</span>
                                        </span>
                                    </x-front::account-nav-link>
                                </div>
                            </div>
                            <div>
                                <p class="px-3 pb-1 pt-1 text-[11px] font-bold uppercase tracking-[0.18em] text-gray-500">Integrations</p>
                                <x-front::account-nav-link href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_DISCORD) }}" :active="request()->routeIs(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_DISCORD->value.'*')">Discord</x-front::account-nav-link>
                            </div>
                            <div>
                                <p class="px-3 pb-1 pt-1 text-[11px] font-bold uppercase tracking-[0.18em] text-gray-500">Billing</p>
                                <x-front::account-nav-link href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_BILLING) }}" :active="request()->routeIs(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_BILLING->value)">
                                    Payment methods
                                    <svg class="size-4 shrink-0" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                        <path d="M12 6h-6a2 2 0 0 0 -2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2 -2v-6" />
                                        <path d="M11 13l9 -9" />
                                        <path d="M15 4h5v5" />
                                    </svg>
                                </x-front::account-nav-link>
                            </div>
                        </nav>
                    </aside>
                @endif

                <div class="min-w-0 rounded-3xl border border-white/10 bg-gray-900/55 p-5 shadow-2xl shadow-black/20 backdrop-blur-xl sm:p-8">
                    @yield('content')
                </div>
            </div>
        </div>
    </main>

    <x-front::footer />
@endsection
