@extends('front.layouts.account-layout')

@section('title', 'Discord Account')
@section('meta_description', 'Manage the Discord account connected to your Project City Build account.')
@section('account_heading', 'Account Settings')
@section('account_description', 'Connect Discord to synchronize your website roles with our Discord server.')

@section('content')
    <h2 class="text-2xl font-bold text-white">Discord account</h2>
    <p class="mt-1 text-sm text-gray-400">Connect or manage the Discord account linked to your profile.</p>

    <hr class="my-6 border-white/10" />

    @if(session()->has('success'))
        <x-success-alert>{{ session()->get('success') }}</x-success-alert>
    @endif

    @if(session()->has('error'))
        <p class="mb-4 rounded-xl border border-red-300/20 bg-red-400/5 p-4 text-sm text-red-200" role="alert">{{ session()->get('error') }}</p>
    @endif

    @if($externalAccount)
        <div class="mb-6 rounded-2xl border border-emerald-300/20 bg-emerald-400/5 p-5">
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-emerald-300">Connected</p>
            <p class="mt-2 text-gray-300">Linked as <span class="font-semibold text-white">{{ $externalAccount->username }}</span>.</p>
        </div>

        <div class="flex flex-wrap gap-3">
            <form method="POST" action="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_DISCORD_SYNC) }}">
                @csrf
                <x-front::button type="submit" scheme="primary" size="md">Request role sync</x-front::button>
            </form>

            <form method="POST" action="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_DISCORD_UNLINK) }}">
                @csrf
                @method('DELETE')
                <x-front::button type="submit" variant="outlined" size="md">Unlink Discord</x-front::button>
            </form>
        </div>
    @else
        <div class="mb-6 rounded-2xl border border-white/10 bg-white/[0.03] p-5">
            <p class="font-semibold text-gray-100">No Discord account connected</p>
            <p class="mt-2 text-sm leading-6 text-gray-400">Connect your Discord account to synchronize your website roles with our Discord server.</p>
        </div>
        <x-front::button href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_DISCORD_CONNECT) }}" scheme="primary" size="md">
            Link Discord account
        </x-front::button>
    @endif
@endsection
