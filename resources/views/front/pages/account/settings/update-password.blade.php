@extends('front.layouts.account-layout')

@section('title', 'Password')
@section('meta_description', 'Update the password for your Project City Build account.')
@section('account_heading', 'Account Settings')
@section('account_description', 'Keep your account secure with a strong, up-to-date password.')

@section('content')
    <h2 class="text-2xl font-bold text-white">Change password</h2>
    <p class="mt-1 text-sm text-gray-400">Update the password used to sign in to your account.</p>

    <hr class="my-6 border-white/10" />

    @error('error')
        <x-validation-error class="mt-6">{{ $message }}</x-validation-error>
    @enderror

    @if(session()->has('success'))
        <x-success-alert class="mt-6">{{ session()->get('success') }}</x-success-alert>
    @endif

    <form
        method="post"
        action="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_PASSWORD_STORE) }}"
        class="flex max-w-xl flex-col items-start"
    >
        @csrf

        <label for="old_password" class="text-sm font-semibold text-gray-200">Current password</label>
        <input
            class="mt-2 w-full rounded-xl border border-white/15 bg-gray-950/60 px-4 py-3 text-sm text-white placeholder:text-gray-500 focus:border-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-400/20 @error('old_password') border-red-400 @enderror"
            id="old_password"
            name="old_password"
            type="password"
            placeholder="Password"
            value="{{ old('old_password') }}"
        />
        @error('old_password')
            <span class="mt-2 text-sm text-red-300">{{ $message }}</span>
        @enderror

        <label for="new_password" class="mt-6 text-sm font-semibold text-gray-200">New password</label>
        <input
            class="mt-2 w-full rounded-xl border border-white/15 bg-gray-950/60 px-4 py-3 text-sm text-white placeholder:text-gray-500 focus:border-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-400/20 @error('new_password') border-red-400 @enderror"
            id="new_password"
            name="new_password"
            type="password"
            placeholder="Password"
            value="{{ old('new_password') }}"
        />
        @error('new_password')
            <span class="mt-2 text-sm text-red-300">{{ $message }}</span>
        @enderror

        <label for="new_password_confirm" class="mt-6 text-sm font-semibold text-gray-200">Confirm new password</label>
        <input
            class="mt-2 w-full rounded-xl border border-white/15 bg-gray-950/60 px-4 py-3 text-sm text-white placeholder:text-gray-500 focus:border-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-400/20 @error('new_password_confirm') border-red-400 @enderror"
            id="new_password_confirm"
            name="new_password_confirm"
            type="password"
            placeholder="Password"
            value="{{ old('new_password_confirm') }}"
        />
        @error('new_password_confirm')
            <span class="mt-2 text-sm text-red-300">{{ $message }}</span>
        @enderror

        <x-front::button type="submit" scheme="primary" size="md" class="mt-6">Update password</x-button>
    </form>
@endsection
