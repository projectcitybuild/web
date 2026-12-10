@extends('front.layouts.account-layout')

@section('title', 'Refresh 2FA Backup')
@section('meta_description', 'View the refreshed backup code for your Project City Build account.')
@section('account_heading', 'Your new backup code')
@section('account_description', 'Store this code somewhere safe before you continue.')

@section('content')
    <h2 class="text-2xl font-bold text-white">Your new backup code</h2>

    <hr class="my-6 border-white/10" />

    <div>
        <label class="text-sm font-semibold text-gray-200">Your new backup code</label>
        <div class="mt-2 overflow-x-auto rounded-xl border border-dashed border-amber-300/40 bg-amber-400/5 p-5 text-center font-mono text-xl font-bold tracking-wider text-amber-100 sm:text-2xl">{{ $backupCode }}</div>
    </div>

    <div class="mt-6 rounded-xl border border-red-300/20 bg-red-400/5 p-4 text-sm leading-6 text-red-100" role="alert">
        You <strong>must</strong> store this code. It is the only way to regain access to your account if you lose your 2FA device.
    </div>

    <x-front::button href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA) }}" scheme="primary" size="md" class="mt-6">
        Finish
    </x-button>
@endsection

