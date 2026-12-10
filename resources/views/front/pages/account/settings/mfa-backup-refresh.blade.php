@extends('front.layouts.account-layout')

@section('title', 'Refresh Backup Code')
@section('meta_description', 'Generate a new two-factor authentication backup code for your Project City Build account.')
@section('account_heading', 'Refresh backup code')
@section('account_description', 'Replace your current recovery code with a new one.')

@section('content')
    <h2 class="text-2xl font-bold text-white">Refresh backup code</h2>

    <hr class="my-6 border-white/10" />

    <div class="rounded-2xl border border-amber-300/20 bg-amber-400/5 p-5">
        <p class="font-semibold text-amber-100">Are you sure you wish to proceed?</p>
        <p class="mt-2 text-sm leading-6 text-gray-300">The old backup code will stop working and you will need to safely store the new one.</p>
    </div>

    <form action="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA_RESET_BACKUP_CONFIRM) }}" method="post" class="mt-8 flex flex-wrap gap-3">
        @csrf

        <x-front::button variant="outlined" size="md" href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA) }}">
            Cancel
        </x-button>

        <x-front::button type="submit" scheme="primary" size="md">
            Refresh Backup Code
        </x-button>
    </form>
@endsection
