@extends('front.layouts.account-layout')

@section('title', 'Email Address')
@section('meta_description', 'Update the email address associated with your Project City Build account.')
@section('account_heading', 'Account Settings')
@section('account_description', 'Manage the email address used for account communication and recovery.')

@section('content')
    <h2 class="text-2xl font-bold text-white">Email address</h2>
    <p class="mt-1 text-sm text-gray-400">The email address associated with your account.</p>

    <hr class="my-6 border-white/10" />

    @error('error')
        <x-validation-error class="mt-6">{{ $message }}</x-validation-error>
    @enderror

    @if(session()->has('success'))
        <x-success-alert class="mt-6">{{ session()->get('success') }}</x-success-alert>
    @endif

    <p class="mt-2 max-w-2xl text-sm leading-6 text-gray-300">We will send a confirmation link to your new email address to complete the change.</p>

    <form
        method="post"
        action="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_EMAIL) }}"
        class="mt-6 flex max-w-xl flex-col items-start"
    >
        @csrf

        <label for="email" class="text-sm font-semibold text-gray-200">New email address</label>
        <input
            class="mt-2 w-full rounded-xl border border-white/15 bg-gray-950/60 px-4 py-3 text-sm text-white placeholder:text-gray-500 focus:border-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-400/20 @error('email') border-red-400 @enderror"
            id="email"
            name="email"
            type="email"
            autocomplete="email"
            placeholder="name@example.com"
            value="{{ old('email', Auth::user()->email) }}"
        />
        @error('email')
            <span class="mt-2 text-sm text-red-300">{{ $message }}</span>
        @enderror

        <x-front::button type="submit" scheme="primary" size="md" class="mt-6">Update email address</x-button>
    </form>
@endsection
