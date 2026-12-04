<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="icon" href="/favicon.ico" sizes="32x32">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <title>{{ config('app.name') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-indigo-700 focus:shadow" data-skip-link>{{ __('nav.skip_to_content') }}</a>
    <x-busy-notice />
        <div class="min-h-screen bg-gray-100 dark:bg-gray-900">
            <header class="mx-auto flex w-full max-w-6xl flex-col items-center gap-4 px-4 pt-6 sm:flex-row sm:justify-between">
                <a href="{{ url('/') }}" aria-label="{{ config('app.name') }}">
                    <x-application-logo class="h-12 w-12 fill-current text-gray-500" />
                </a>
                <x-locale-picker />
            </header>

            <main id="main-content" tabindex="-1" class="mx-auto w-full max-w-6xl px-4 pb-12 pt-6 focus:outline-none">
                <h1 class="text-center text-3xl font-bold text-gray-800 dark:text-gray-100 sm:text-4xl">{{ config('app.name') }}</h1>
                <p class="mx-auto mt-4 max-w-3xl text-center text-base leading-relaxed text-gray-600 dark:text-gray-300">{{ __('home.pitch') }}</p>

                <div class="mx-auto mt-8 flex w-full max-w-3xl flex-col gap-3 sm:flex-row sm:flex-wrap sm:justify-center">
                    <x-button :href="route('login')" variant="primary" class="min-h-14 w-full px-6 py-4 text-base text-center sm:w-auto sm:min-w-52">{{ __('common.log_in') }}</x-button>

                    @if ($showGenerator)
                        <x-button :href="$generatorUrl" variant="secondary" class="min-h-14 w-full px-6 py-4 text-base text-center sm:w-auto sm:min-w-52">{{ __('home.generate_test_accounts') }}</x-button>
                    @endif

                    @if ($showGuest)
                        <form method="POST" action="{{ route('guest.login') }}" class="w-full sm:w-auto">
                            @csrf
                            <x-button type="submit" variant="secondary" class="min-h-14 w-full px-6 py-4 text-base sm:min-w-52">{{ __('home.enter_as_guest') }}</x-button>
                        </form>
                    @endif
                </div>

                @if (config('olym.registration_open') && Route::has('register'))
                    <p class="mt-4 text-center text-sm text-gray-600 dark:text-gray-400">
                        <a href="{{ route('register') }}" class="underline rounded-md hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 dark:text-gray-300 dark:hover:text-gray-100">{{ __('common.register') }}</a>
                    </p>
                @endif

                <ul class="mb-0 mt-10 grid list-none grid-cols-1 gap-4 ps-0 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($cards as $card)
                        <li class="min-w-0"><x-card class="h-full border border-gray-200 dark:border-gray-700">
                            <h2 class="mb-1 text-base font-semibold text-gray-900 dark:text-gray-100">{{ __('home.'.$card.'_title') }}</h2>
                            <p class="mb-0 text-sm leading-relaxed text-gray-600 dark:text-gray-400">{{ __('home.'.$card.'_body') }}</p>
                        </x-card></li>
                    @endforeach
                </ul>
            </main>
        </div>
    </body>
</html>
