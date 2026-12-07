@extends('front.layouts.account-layout')

@section('title', 'Donations')
@section('meta_description', 'Review your Project City Build donations and supporter status.')
@section('account_heading', 'Your Donations')
@section('account_description', 'A history of your contributions and the perks connected to your account.')

@section('content')
    <section aria-labelledby="donations-heading">
        <div class="flex flex-col gap-2 border-b border-white/10 pb-6 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-amber-400">Thank you for keeping us online</p>
                <h2 id="donations-heading" class="mt-1 text-2xl font-bold text-white">Your donations</h2>
            </div>
            <p class="text-sm text-gray-400">A record of your contributions to help keep us running.</p>
        </div>

        @if ($donations->count() == 0)
            <x-front::empty-state
                icon="credit-card"
                title="You have not made any donations"
                description="Your contributions will appear here."
            />
        @else
            <div class="mt-6 overflow-x-auto rounded-2xl border border-white/10">
                <table class="w-full text-left text-sm">
                    <thead class="bg-white/[0.04] text-xs uppercase tracking-wide text-gray-400">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-semibold">Amount</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Donation date</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/10">
                    @foreach ($donations as $donation)
                        <tr class="transition-colors hover:bg-white/[0.03]">
                            <td class="whitespace-nowrap px-4 py-4 font-semibold text-amber-200">{{ $donation->formattedPaidAmount() }} {{ $donation->payment?->paid_currency }}</td>
                            <td class="whitespace-nowrap px-4 py-4 text-gray-300">{{ $donation->created_at?->utc() ?? "Unknown" }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="mt-8 border-t border-white/10 pt-8" aria-labelledby="perks-heading">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-amber-400">Supporter benefits</p>
            <h2 id="perks-heading" class="mt-1 text-2xl font-bold text-white">Your perks</h2>
        </div>

        @if ($donationPerks->count() == 0)
            <x-front::empty-state
                icon="gift"
                title="No perks yet"
                description="Any active supporter benefits will be listed here."
            />
        @else
            <div class="mt-6 overflow-x-auto rounded-2xl border border-white/10">
                <table class="w-full text-left text-sm">
                    <thead class="bg-white/[0.04] text-xs uppercase tracking-wide text-gray-400">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-semibold">Perk</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Start date</th>
                            <th scope="col" class="px-4 py-3 font-semibold">End date</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/10">
                    @foreach ($donationPerks as $perk)
                        <tr class="transition-colors hover:bg-white/[0.03]">
                            <td class="whitespace-nowrap px-4 py-4 text-gray-200">{{ $perk->donationTier?->name ?? '-' }}</td>
                            <td class="whitespace-nowrap px-4 py-4">
                                <span @class([
                                    'rounded-full px-2.5 py-1 text-xs font-semibold',
                                    'bg-emerald-400/10 text-emerald-300' => $perk->isActive(),
                                    'bg-white/5 text-gray-400' => ! $perk->isActive(),
                                ])>{{ $perk->isActive() ? 'Active' : 'Expired' }}</span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-4 text-gray-300">{{ $perk->donation->created_at?->toFormattedDateString() ?? "Unknown" }}</td>
                            <td class="whitespace-nowrap px-4 py-4 text-gray-300">
                                @if ($perk->expires_at !== null && $perk->isActive())
                                    {{ $perk->expires_at->utc() }} UTC
                                @else
                                    -
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <p class="mt-4 text-xs leading-5 text-gray-500">End dates are automatically extended while a related subscription remains active.</p>
    </section>
@endsection
