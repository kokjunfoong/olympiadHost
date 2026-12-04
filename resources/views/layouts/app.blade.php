<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    {{-- Upgrade only when the site itself is served over https, so an http quickstart keeps its assets. --}}
    @if (\App\Providers\AppServiceProvider::shouldForceHttps(config('app.force_https'), (string) config('app.url')))
    <meta http-equiv="Content-Security-Policy" content="upgrade-insecure-requests">
    @endif
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <title>{{ config('app.name', 'OlymProject') }}</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

    <!-- Scripts -->
    @auth
        @if (config('olym.live.enabled'))
            @php($liveConfig = array_filter(\Illuminate\Support\Arr::only(config('olym.live'), ['key', 'host', 'port', 'scheme'])))
            <script nonce="{{ Vite::cspNonce() }}">window.OLYM_LIVE = {{ \Illuminate\Support\Js::from($liveConfig) }};</script>
        @endif
    @endauth
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="font-sans antialiased">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-indigo-700 focus:shadow dark:focus:bg-gray-800 dark:focus:text-indigo-300" data-skip-link>{{ __('nav.skip_to_content') }}</a>
    <x-busy-notice />
    <div class="min-h-screen bg-gray-100 dark:bg-gray-900">
        @auth
            <livewire:layout.navigation />
            <livewire:tour />
        @endauth

        <!-- Page Heading -->
        @if (isset($header))
            <header class="bg-white dark:bg-gray-800 shadow">
                <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                    {{ $header }}
                </div>
            </header>
        @endif

        <!-- Page Content -->
        <main id="main-content" tabindex="-1" class="focus:outline-none">
            <x-flash />
            {{ $slot }}
        </main>
    </div>
</body>

</html>
