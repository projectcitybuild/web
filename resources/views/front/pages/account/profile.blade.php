@extends('front.layouts.account-layout')

@section('title', 'Your Account')
@section('meta_description', 'Manage your Project City Build account profile.')
@section('account_heading')Welcome back, {{ $account->username }}@endsection
@section('account_description', 'Your account overview and community roles.')

@section('content')
    @if (session()->has('success'))
        <x-success-alert class="mb-6">{{ session()->get('success') }}</x-success-alert>
    @endif

    <section aria-labelledby="minecraft-accounts-heading">
        <div class="border-b border-white/10 pb-6 sm:flex-row sm:items-end sm:justify-between">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-amber-400">Game profile</p>
            <h2 id="minecraft-accounts-heading" class="mt-1 text-2xl font-bold text-white">Linked Minecraft accounts</h2>
            <p class="max-w-xl text-sm leading-6 text-gray-400">Linking your account automatically applies your rank in-game.</p>
        </div>

        @if ($account->minecraftAccount->isEmpty())
            <x-front::empty-state
                icon="broken-chain"
                title="No Minecraft account linked"
            />
        @else
            <div class="mt-6 grid gap-3">
                @foreach ($account->minecraftAccount as $minecraftAccount)
                    <div class="flex flex-wrap items-center gap-4 rounded-2xl border border-white/10 bg-gray-950/50 p-4 sm:p-5">
                        <img src="https://minotar.net/helm/{{ $minecraftAccount->uuid }}/64" class="size-14 rounded-xl border border-white/10 bg-gray-800" alt="">

                        <div class="min-w-0 grow">
                            <h3 class="truncate text-lg font-bold text-white">
                                {{ $minecraftAccount->alias ?? 'No known name' }}
                            </h3>
                            <p class="mt-1 break-all font-mono text-xs text-gray-400 sm:text-sm">UUID: {{ $minecraftAccount->uuid }}</p>
                            <p class="mt-1 text-xs text-gray-500">
                                @if ($minecraftAccount->last_seen_at)
                                    Last seen {{ $minecraftAccount->last_seen_at->diffForHumans() }}
                                @else
                                    Not seen online
                                @endif
                            </p>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <x-front::button href="{{ route('front.profile.show', $minecraftAccount->uuid) }}" scheme="primary" size="md" class="w-full sm:w-auto transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-400">
                                Public profile
                                <svg class="size-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                                </svg>
                            </x-front::button>

                            <form action="{{ route('front.account.games.delete', $minecraftAccount) }}" method="post" class="w-full sm:w-auto" onsubmit="return window.confirm('Are you sure you want to unlink this Minecraft account?')">
                                @csrf
                                @method('delete')
                                <x-front::button type="submit" variant="outlined" scheme="danger" size="md" class="w-full sm:w-auto transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-300">
                                    <svg class="size-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M18 7.5 7.5 18m0-10.5L18 18" />
                                    </svg>
                                    Unlink
                                </x-front::button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="mt-8 flex flex-col gap-4 rounded-2xl border border-amber-400/20 bg-gradient-to-br from-amber-400/[0.06] to-transparent p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-amber-400">Want to switch accounts?</p>
                <p class="mt-2 text-sm leading-6 text-gray-300">Type <strong class="font-mono text-amber-200">/sync</strong> in-game and follow the instructions to add or switch your Minecraft account.</p>
            </div>
        </div>
    </section>
@endsection
