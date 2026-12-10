@extends('front.layouts.account-layout')

@section('title', 'Username')
@section('meta_description', 'Update the username for your Project City Build account.')
@section('account_heading', 'Account Settings')
@section('account_description', 'Choose the name displayed across your Project City Build account.')

@section('content')
    <h2 class="text-2xl font-bold text-white">Username</h2>
    <p class="mt-1 text-sm text-gray-400">The display name for your account.</p>

    <hr class="my-6 border-white/10" />

    @error('error')
        <x-validation-error class="mt-6">{{ $message }}</x-validation-error>
    @enderror

    @if(session()->has('success'))
        <x-success-alert class="mt-6">{{ session()->get('success') }}</x-success-alert>
    @endif

    <form
        method="post"
        action="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_USERNAME) }}"
        class="mt-6 flex max-w-xl flex-col items-start"
    >
        @csrf

        <label for="username" class="text-sm font-semibold text-gray-200">Display name</label>
        <input
            class="mt-2 w-full rounded-xl border border-white/15 bg-gray-950/60 px-4 py-3 text-sm text-white placeholder:text-gray-500 focus:border-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-400/20 @error('username') border-red-400 @enderror"
            id="username"
            name="username"
            type="text"
            autocomplete="username"
            placeholder="Enter your username"
            value="{{ old('username', Auth::user()->username) }}"
        />
        @error('username')
            <span class="mt-2 text-sm text-red-300">{{ $message }}</span>
        @enderror

        <x-front::button type="submit" scheme="primary" size="md" class="mt-6">Update username</x-button>
    </form>
@endsection
