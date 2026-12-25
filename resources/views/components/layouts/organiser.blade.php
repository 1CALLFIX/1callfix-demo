@props([
    'title' => null,
])

@php
    $platformName = \App\Models\Setting::get('branding.platform_name', '1CallFix');
    // Events E1: the organiser portal, same app-style bottom bar as the hotel portal.
    $navItems = [
        ['label' => 'Home', 'route' => 'organiser.dashboard', 'icon' => 'home'],
        ['label' => 'Events', 'route' => 'organiser.events', 'icon' => 'ticket'],
        ['label' => 'Organiser', 'route' => 'organiser.details', 'icon' => 'squares', 'also' => ['organiser.certificate']],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $title ? $title.' · '.$platformName.' Events' : $platformName.' Events' }}</title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#db2777">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @auth<meta name="cf-signed-in" content="{{ auth()->id() }}">@endauth {{-- read by resources/js/native-app.js (Android apps only) --}}
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <link rel="icon" href="{{ asset('icons/icon.svg') }}" type="image/svg+xml">
    @fonts
    {{-- FCM web-push registration, same as the partner and seller layouts: pushes reach an organiser with the portal closed. --}}
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/push-notifications.js'])
    @livewireStyles
</head>
<body class="min-h-full bg-slate-50 text-slate-900 antialiased flex flex-col">
    <a href="#organiser-main" class="skip-link">Skip to main content</a>

    @auth
        <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur">
            <x-partner.app-badge app="organiser" variant="strip" />
            <div class="mx-auto flex max-w-5xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
                <a href="{{ route('organiser.dashboard') }}" wire:navigate class="truncate text-base font-bold tracking-tight">
                    {{ $platformName }} <x-partner.app-badge app="organiser" class="ml-1 align-middle" />
                </a>
                @unless (\App\Support\FillIn::staff())
                <form method="POST" action="{{ route('provider.logout') }}">
                    @csrf
                    <button type="submit" class="text-sm font-medium text-slate-600 hover:text-slate-900">Sign out</button>
                </form>
                @endunless
            </div>
        </header>
        <x-partner.fill-in-bar />
    @endauth

    <main id="organiser-main" tabindex="-1" class="mx-auto w-full max-w-5xl flex-1 px-4 py-5 focus:outline-none sm:px-6" @auth style="padding-bottom: calc(5.5rem + env(safe-area-inset-bottom, 0px));" @endauth>
        {{ $slot }}

        @auth
            <x-ui.app-version class="mt-10 text-center" />
        @endauth
    </main>

    @auth
        @unless (\App\Support\FillIn::staff())
            <x-partner.bottom-nav :items="$navItems" label="Organiser sections" />
        @endunless
    @endauth

    @livewireScripts
    {{-- "Saved" / "Not saved" beside the Save button (owner 2026-11-07), same as admin. --}}
    <script data-navigate-once src="{{ asset('js/admin-save-feedback.js') }}?v={{ @filemtime(public_path('js/admin-save-feedback.js')) }}"></script>
    @stack('scripts')
    <x-app-update />
</body>
</html>
