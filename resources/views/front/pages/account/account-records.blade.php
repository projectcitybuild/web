@extends('front.layouts.account-layout')

@section('title', 'Records')
@section('meta_description', 'Review records associated with your Project City Build account.')
@section('account_heading', 'Your records')
@section('account_description', 'Follow the progress of your applications and requests.')

@section('content')
    <section aria-labelledby="builder-applications-heading">
        <div class="flex flex-col gap-3 border-b border-white/10 pb-6 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-amber-400">Build rank</p>
                <h2 id="builder-applications-heading" class="mt-1 text-2xl font-bold text-white">Builder rank applications</h2>
            </div>
            <a href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_RANK_UP) }}" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-xl bg-amber-400 px-4 py-2 text-sm font-bold text-gray-950 transition-colors hover:bg-amber-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-400">
                Create application
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="size-4" aria-hidden="true">
                    <path fill-rule="evenodd" d="M2 10a.75.75 0 0 1 .75-.75h12.59l-2.1-1.95a.75.75 0 1 1 1.02-1.1l3.5 3.25a.75.75 0 0 1 0 1.1l-3.5 3.25a.75.75 0 1 1-1.02-1.1l2.1-1.95H2.75A.75.75 0 0 1 2 10Z" clip-rule="evenodd" />
                </svg>
            </a>
        </div>

        @if ($builderRankApplications->count() == 0)
            <x-front::empty-state
                title="No applications yet"
                description="Your builder rank applications will be listed here."
            />
        @else
            <div class="mt-6 overflow-x-auto rounded-2xl border border-white/10">
                <table class="w-full text-left text-sm">
                    <thead class="bg-white/[0.04] text-xs uppercase tracking-wide text-gray-400">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-semibold">Date</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Minecraft alias</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Build location</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/10">
                    @foreach ($builderRankApplications as $app)
                        <tr class="transition-colors hover:bg-white/[0.03]">
                            <td class="whitespace-nowrap px-4 py-4">
                                <a href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_RANK_UP_STATUS, $app) }}" class="font-medium text-amber-200 hover:text-amber-100">
                                    {{ $app->created_at?->utc() ?? "Unknown" }}
                                </a>
                            </td>
                            <td class="whitespace-nowrap px-4 py-4 text-gray-300">{{ $app->status->humanReadable() }}</td>
                            <td class="whitespace-nowrap px-4 py-4 text-gray-300">{{ $app->minecraft_alias }}</td>
                            <td class="px-4 py-4 text-gray-300">{{ $app->build_location }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="mt-8 border-t border-white/10 pt-8" aria-labelledby="ban-appeals-heading">
        <div class="flex flex-col gap-3 border-b border-white/10 pb-6 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-amber-400">Account support</p>
                <h2 id="ban-appeals-heading" class="mt-1 text-2xl font-bold text-white">Ban appeals</h2>
            </div>
            <a href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_APPEAL) }}" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-xl border border-white/15 px-4 py-2 text-sm font-semibold text-gray-200 transition-colors hover:border-amber-400/40 hover:bg-amber-400/5 hover:text-amber-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-400">
                Create appeal
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="size-4" aria-hidden="true">
                    <path fill-rule="evenodd" d="M2 10a.75.75 0 0 1 .75-.75h12.59l-2.1-1.95a.75.75 0 1 1 1.02-1.1l3.5 3.25a.75.75 0 0 1 0 1.1l-3.5 3.25a.75.75 0 1 1-1.02-1.1l2.1-1.95H2.75A.75.75 0 0 1 2 10Z" clip-rule="evenodd" />
                </svg>
            </a>
        </div>

        @if ($banAppeals->count() == 0)
            <x-front::empty-state
                title="No appeals yet"
                description="Any ban appeals you submit will appear here."
            />
        @else
            <div class="mt-6 overflow-x-auto rounded-2xl border border-white/10">
                <table class="w-full text-left text-sm">
                    <thead class="bg-white/[0.04] text-xs uppercase tracking-wide text-gray-400">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-semibold">Date</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Status</th>
                            <th scope="col" class="px-4 py-3 font-semibold">Minecraft UUID</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/10">
                    @foreach ($banAppeals as $banAppeal)
                        <tr class="transition-colors hover:bg-white/[0.03]">
                            <td class="whitespace-nowrap px-4 py-4">
                                <a href="{{ route(\App\Http\Routes\RoutesWebFront::FRONT_APPEAL_SHOW, $banAppeal) }}" class="font-medium text-amber-200 hover:text-amber-100">
                                    {{ $banAppeal->created_at?->utc() ?? "Unknown" }}
                                </a>
                            </td>
                            <td class="whitespace-nowrap px-4 py-4 text-gray-300">{{ $banAppeal->status->humanReadable() }}</td>
                            <td class="whitespace-nowrap px-4 py-4 font-mono text-xs text-gray-400">{{ $banAppeal->minecraft_uuid }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
