@extends('front.layouts.account-layout')

@section('title', 'Disable 2FA')
@section('meta_description', 'Disable two-factor authentication for your Project City Build account.')
@section('account_heading', 'Disable two-factor authentication')
@section('account_description', 'Review what will change before turning off this sign-in protection.')

@section('content')
    <h2 class="text-2xl font-bold text-white">Disable two-factor authentication</h2>

    <hr class="my-6 border-white/10" />

    <div class="rounded-2xl border border-red-300/20 bg-red-400/5 p-5">
        <p class="font-semibold text-red-100">Are you sure you wish to proceed?</p>
        <p class="mt-2 text-sm leading-6 text-gray-300">
        You will no longer need the registered device to authenticate. You can re-enable 2FA at any time, but
        you will be given a different code and backup code.
        </p>
    </div>

    <form action="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA_DISABLE_CONFIRM) }}" method="post" class="mt-8 flex flex-wrap gap-3">
        @csrf
        @method('DELETE')

        <x-front::button variant="outlined" href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA) }}">
            Cancel
        </x-button>

        <x-front::button type="submit" scheme="primary" size="md">
            Disable 2FA
        </x-button>
    </form>
@endsection
