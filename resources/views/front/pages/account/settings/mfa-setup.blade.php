@extends('front.layouts.account-layout')

@section('title', 'Setup 2FA')
@section('meta_description', 'Set up two-factor authentication for your Project City Build account.')
@section('account_heading', 'Set up two-factor authentication')
@section('account_description', 'Follow the steps to protect your account with an authenticator app.')

@section('content')
    <h2 class="text-2xl font-bold text-white">Enable two-factor authentication</h2>
    <p class="mt-1 text-sm text-gray-400">Follow each step to secure your account with an authenticator app.</p>

    <hr class="my-6 border-white/10" />

    <form action="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA_FINISH) }}" method="post" class="space-y-4">
        @csrf

        @error('error')
            <x-validation-error class="mt-6">{{ $message }}</x-validation-error>
        @enderror

        <section class="rounded-2xl border border-white/10 bg-white/[0.02] p-5 sm:p-6">
            <h3 class="mb-3 flex flex-row items-center gap-2 text-lg font-bold text-white">
                <span class="rounded-full bg-amber-400/10 px-3 py-1 text-xs font-bold uppercase tracking-wide text-amber-200">Step 1</span>
                Download a 2FA app
            </h3>
            <p class="text-sm leading-6 text-gray-300">
                You'll need an app on your phone to set up 2-factor authentication, like
                <a href="https://www.microsoft.com/en-us/account/authenticator" class="text-amber-200 underline decoration-amber-400/40 underline-offset-4 hover:text-amber-100">Microsoft Authenticator</a>, or
                <a href="https://apps.apple.com/us/app/raivo-authenticator/id1459042137" class="text-amber-200 underline decoration-amber-400/40 underline-offset-4 hover:text-amber-100">Raivo</a> (iOS).
            </p>
        </section>

        <section class="rounded-2xl border border-white/10 bg-white/[0.02] p-5 sm:p-6">
            <h3 class="mb-3 flex flex-row items-center gap-2 text-lg font-bold text-white">
                <span class="rounded-full bg-amber-400/10 px-3 py-1 text-xs font-bold uppercase tracking-wide text-amber-200">Step 2</span>
                Save your backup code
            </h3>

            <p class="text-sm leading-6 text-gray-300">You need to save your backup code somewhere safe. If you ever lose access to your
                authentication
                app you can use this to disable 2FA on your account.</p>

            <div class="my-5">
                <label class="text-sm font-semibold text-gray-200">Your backup code</label>
                <div class="mt-2 overflow-x-auto rounded-xl border border-dashed border-amber-300/40 bg-amber-400/5 p-5 text-center font-mono text-xl font-bold tracking-wider text-amber-100 sm:text-2xl">{{ $backupCode }}</div>
            </div>

            <p class="text-sm text-gray-300">Confirm that you've saved this code somewhere safe:</p>

            <div class="mt-3 rounded-xl border border-white/10 bg-gray-950/50 p-4 text-gray-100 @error('backup_saved') border-red-300/50 @enderror">
                <label class="flex flex-row items-center gap-3 text-sm">
                    <input
                        type="checkbox"
                        name="backup_saved"
                        class="
                            rounded border-white/20 bg-gray-800 text-amber-400 focus:ring-amber-400
                        "
                        value="1"
                        @if(old('backup_saved', 0) == 1) checked @endif
                    >
                    I've saved this code somewhere safe
                </label>
            </div>
            @error('backup_saved')
                <span class="mt-2 block text-sm text-red-300">{{ $message }}</span>
            @enderror

        </section>

        <section class="rounded-2xl border border-white/10 bg-white/[0.02] p-5 sm:p-6">
            <h3 class="mb-3 flex flex-row items-center gap-2 text-lg font-bold text-white">
                <span class="rounded-full bg-amber-400/10 px-3 py-1 text-xs font-bold uppercase tracking-wide text-amber-200">Step 3</span>
                Scan the QR Code
            </h3>

            <div>
                <p class="text-sm text-gray-300">Scan this QR code using your 2FA app:</p>

                <div class="mt-6">
                    <div class="inline-block rounded bg-white p-2">{!! $qrSvg !!}</div>

                    <div class="mt-6 text-sm text-gray-400">
                        If you can't scan the code, manually enter the key
                        <div class="mt-2 break-all font-mono text-lg font-bold text-gray-100">{{ $secretKey }}</div>
                    </div>
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-white/10 bg-white/[0.02] p-5 sm:p-6">
            <h3 class="mb-3 flex flex-row items-center gap-2 text-lg font-bold text-white">
                <span class="rounded-full bg-amber-400/10 px-3 py-1 text-xs font-bold uppercase tracking-wide text-amber-200">Step 4</span>
                Enter a Code
            </h3>

            <p class="text-sm text-gray-300">Enter the current code your 2FA app generates:</p>

            <div class="flex flex-col items-start">
                <label for="code" class="mt-6 text-sm font-semibold text-gray-200">2FA code</label>
                <input
                    class="mt-2 w-full max-w-xs rounded-xl border border-white/15 bg-gray-950/60 px-4 py-3 text-sm text-white placeholder:text-gray-500 focus:border-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-400/20 @error('code') border-red-400 @enderror"
                    maxlength="6"
                    inputmode="numeric"
                    pattern="[0-9]*"
                    autocomplete="one-time-code"
                    size="6"
                    name="code"
                    id="code"
                    type="text"
                />
                @error('code')
                    <span class="mt-2 text-sm text-red-300">{{ $message }}</span>
                @enderror
            </div>
        </section>

        <x-front::button type="submit" scheme="primary">Enable 2FA</x-button>
    </form>
@endsection
