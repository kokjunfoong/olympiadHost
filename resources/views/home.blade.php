<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <div class="min-h-screen bg-gray-100 dark:bg-gray-900">
            <header class="mx-auto flex w-full max-w-6xl flex-col items-center gap-4 px-4 pt-6 sm:flex-row sm:justify-between">
                <a href="{{ url('/') }}" aria-label="{{ config('app.name') }}">
                    <x-application-logo class="h-12 w-12 fill-current text-gray-500" />
                </a>
                <x-locale-picker />
            </header>

            <main class="mx-auto w-full max-w-6xl px-4 pb-12 pt-6">
                <h1 class="text-center text-3xl font-bold text-gray-800 dark:text-gray-100 sm:text-4xl">{{ config('app.name') }}</h1>
                <p class="mx-auto mt-4 max-w-3xl text-center text-base leading-relaxed text-gray-600 dark:text-gray-300">{{ __('home.pitch') }}</p>

                <div class="mx-auto mt-8 flex w-full max-w-3xl flex-col gap-3 sm:flex-row sm:flex-wrap sm:justify-center">
                    <a href="{{ route('login') }}" class="inline-flex min-h-14 w-full items-center justify-center rounded-md border border-transparent bg-indigo-600 px-6 py-4 text-center text-base font-semibold text-white shadow-sm hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-gray-900 sm:w-auto sm:min-w-52">{{ __('home.log_in') }}</a>

                    @if ($showGenerator)
                        <a href="{{ $generatorUrl }}" class="inline-flex min-h-14 w-full items-center justify-center rounded-md border border-gray-300 bg-white px-6 py-4 text-center text-base font-semibold text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 dark:hover:bg-gray-700 dark:focus:ring-offset-gray-900 sm:w-auto sm:min-w-52">{{ __('home.generate_test_accounts') }}</a>
                    @endif

                    @if ($showGuest)
                        <form method="POST" action="{{ route('guest.login') }}" class="w-full sm:w-auto">
                            @csrf
                            <button type="submit" class="inline-flex min-h-14 w-full items-center justify-center rounded-md border border-gray-300 bg-white px-6 py-4 text-center text-base font-semibold text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 dark:hover:bg-gray-700 dark:focus:ring-offset-gray-900 sm:min-w-52">{{ __('home.enter_as_guest') }}</button>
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
                        <li class="min-w-0 rounded-lg border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                            <h2 class="mb-1 text-base font-semibold text-gray-900 dark:text-gray-100">{{ __('home.'.$card.'_title') }}</h2>
                            <p class="mb-0 text-sm leading-relaxed text-gray-600 dark:text-gray-400">{{ __('home.'.$card.'_body') }}</p>
                        </li>
                    @endforeach
                </ul>
            </main>
        </div>
    </body>
</html>
