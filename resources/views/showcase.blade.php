@php
    // Heroicons (outline, 24px) paths per card icon.
    $icons = [
        'check' => 'M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
        'language' => 'm10.5 21 5.25-11.25L21 21m-9-3h7.5M3 5.621a48.474 48.474 0 0 1 6-.371m0 0c1.12 0 2.233.038 3.334.114M9 5.25V3m3.334 2.364C11.176 10.658 7.69 15.08 3 17.502m9.334-12.138c.896.061 1.785.147 2.666.257m-4.589 8.495a18.023 18.023 0 0 1-3.827-5.802',
        'sparkles' => 'M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.09 3.09Z',
        'columns' => 'M9 4.5v15m6-15v15m-10.875 0h15.75c.621 0 1.125-.504 1.125-1.125V5.625c0-.621-.504-1.125-1.125-1.125H4.125C3.504 4.5 3 5.004 3 5.625v12.75c0 .621.504 1.125 1.125 1.125Z',
        'chat' => 'M8.625 12a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0ZM2.25 12.76c0 1.6 1.123 2.994 2.707 3.227 1.087.16 2.185.283 3.293.369V21l4.184-4.183a1.14 1.14 0 0 1 .778-.332 48.294 48.294 0 0 0 5.83-.498c1.585-.233 2.708-1.626 2.708-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z',
        'map' => 'M9 6.75V15m6-6v8.25m.503 3.498 4.875-2.437c.381-.19.622-.58.622-1.006V4.82c0-.836-.88-1.38-1.628-1.006l-3.869 1.934c-.317.159-.69.159-1.006 0L9.503 3.252a1.125 1.125 0 0 0-1.006 0L3.622 5.689C3.24 5.88 3 6.27 3 6.695V19.18c0 .836.88 1.38 1.628 1.006l3.869-1.934c.317-.159.69-.159 1.006 0l4.994 2.497c.317.158.69.158 1.006 0Z',
        'comment' => 'M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.129.166 2.27.293 3.423.379.35.026.67.21.865.501L12 21l2.755-4.133a1.14 1.14 0 0 1 .865-.501 48.172 48.172 0 0 0 3.423-.379c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z',
        'document' => 'M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z',
        'scale' => 'M12 3v17.25m0 0c-1.472 0-2.882.265-4.185.75M12 20.25c1.472 0 2.882.265 4.185.75M18.75 4.97A48.416 48.416 0 0 0 12 4.5c-2.291 0-4.545.16-6.75.47m13.5 0c1.01.143 2.01.317 3 .52m-3-.52 2.62 10.726c.122.499-.106 1.028-.589 1.202a5.988 5.988 0 0 1-2.031.352 5.988 5.988 0 0 1-2.031-.352c-.483-.174-.711-.703-.59-1.202L18.75 4.971Zm-16.5.52c.99-.203 1.99-.377 3-.52m0 0 2.62 10.726c.122.499-.106 1.028-.589 1.202a5.989 5.989 0 0 1-2.031.352 5.989 5.989 0 0 1-2.031-.352c-.483-.174-.711-.703-.59-1.202L5.25 4.971Z',
        'trophy' => 'M16.5 18.75h-9m9 0a3 3 0 0 1 3 3h-15a3 3 0 0 1 3-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 0 1-.982-3.172M9.497 14.25a7.454 7.454 0 0 0 .981-3.172M5.25 4.236c-.982.143-1.954.317-2.916.52A6.003 6.003 0 0 0 7.73 9.728M5.25 4.236V4.5c0 2.108.966 3.99 2.48 5.228M5.25 4.236V2.721C7.456 2.41 9.71 2.25 12 2.25c2.291 0 4.545.16 6.75.47v1.516M7.73 9.728a6.726 6.726 0 0 0 2.748 1.35m8.272-6.842V4.5c0 2.108-.966 3.99-2.48 5.228m2.48-5.492a46.32 46.32 0 0 1 2.916.52 6.003 6.003 0 0 1-5.395 4.972m0 0a6.726 6.726 0 0 1-2.749 1.35m0 0a6.772 6.772 0 0 1-3.044 0',
        'chip' => 'M8.25 3v1.5M4.5 8.25H3m18 0h-1.5M4.5 12H3m18 0h-1.5m-15 3.75H3m18 0h-1.5M8.25 19.5V21M12 3v1.5m0 15V21m3.75-18v1.5m0 15V21m-9-1.5h10.5a2.25 2.25 0 0 0 2.25-2.25V6.75a2.25 2.25 0 0 0-2.25-2.25H6.75A2.25 2.25 0 0 0 4.5 6.75v10.5a2.25 2.25 0 0 0 2.25 2.25Zm.75-12h9v9h-9v-9Z',
        'clock' => 'M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
        'users' => 'M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z',
        'play' => 'M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 0 1 0 1.972l-11.54 6.347a1.125 1.125 0 0 1-1.667-.986V5.653Z',
    ];
    $button = 'inline-flex items-center rounded-md no-underline hover:text-white bg-indigo-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-indigo-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2';
@endphp
<x-app-layout>
    <x-slot name="header">
        <x-page-header>{{ __('showcase.showcase') }} <x-help key="showcase.page" /></x-page-header>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            @php
                $tabs = ['all' => __('showcase.tab_all'), 'mine' => __('showcase.tab_mine')];
            @endphp
            <nav class="mb-4 flex gap-2 border-b border-gray-200 dark:border-gray-700" aria-label="{{ __('showcase.showcase_views') }}" data-showcase-tabs>
                @foreach ($tabs as $key => $label)
                    <a href="{{ route('showcase', $key === 'mine' ? ['tab' => 'mine'] : []) }}"
                        @if ($tab === $key) aria-current="page" @endif
                        @class(['-mb-px border-b-2 px-3 py-2 text-sm font-medium no-underline', 'border-indigo-600 text-indigo-700 dark:text-indigo-300' => $tab === $key, 'border-transparent text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-gray-200' => $tab !== $key])
                        data-tab="{{ $key }}">{{ $label }} <span class="ms-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700 dark:bg-gray-700 dark:text-gray-200">{{ $counts[$key] }}</span></a>
                @endforeach
            </nav>
            <p class="mb-6 text-sm text-gray-600 dark:text-gray-400">
                {{ $tab === 'mine' ? __('showcase.only_what_your_account_can') : __('showcase.every_feature_of_the_site') }}
            </p>
            @if ($cards === [])
                <p class="text-sm text-gray-600 dark:text-gray-400" data-showcase-empty>{{ __('showcase.your_account_cannot_open_any') }}</p>
            @endif
            @php
                $aiClient = app(\App\Ai\Contracts\AiClient::class);
                $showAiWarning = ! \App\Ai\AiAccess::denied() && collect($cards)->contains(function ($card) use ($aiClient) {
                    return match ($card['id']) {
                        'help_chat' => $card['state'] === 'action',
                        'ai_translation', 'model_compare' => $card['state'] === 'link' && $aiClient->available('translation'),
                        'answer_reading' => $card['state'] === 'link' && $aiClient->available('answer_reading'),
                        default => false,
                    };
                });
            @endphp
            @if ($showAiWarning)
                <div data-showcase-ai-warning>
                    <x-ai-warning />
                </div>
            @endif
            @php
                // A site-wide limit (scope "site": a site setting, no AI provider) is the same for every
                // account, so it stays in its category. The section below is only what this account cannot use.
                $accountLocked = fn ($card) => $card['state'] === 'locked' && ($card['scope'] ?? 'account') !== 'site';
                $usable = array_values(array_filter($cards, fn ($card) => ! $accountLocked($card)));
                $unavailable = array_values(array_filter($cards, $accountLocked));
            @endphp
            @foreach (\App\Support\Showcase\ShowcaseCards::grouped($usable) as $group)
                <section class="mb-6" data-category="{{ $group['category'] }}">
                    <h2 class="mb-4 text-base font-semibold text-gray-900 dark:text-gray-100">{{ __('showcase.category_'.$group['category']) }}</h2>
                    <ul class="mb-0 list-none ps-0 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-showcase>
                @foreach ($group['cards'] as $card)
                    @php $dim = in_array($card['state'], ['locked', 'missing'], true); @endphp
                    <li data-card="{{ $card['id'] }}" data-state="{{ $card['state'] }}"
                        @class(['flex flex-col rounded-lg border p-4 shadow-sm', 'border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800' => ! $dim, 'border-dashed border-gray-300 bg-gray-50 opacity-90 dark:border-gray-600 dark:bg-gray-900' => $dim])>
                        <div class="flex items-start gap-3">
                            <span @class(['flex h-10 w-10 shrink-0 items-center justify-center rounded-full', 'bg-indigo-50 text-indigo-600 dark:bg-indigo-900/40 dark:text-indigo-300' => ! $dim, 'bg-gray-200 text-gray-400 dark:bg-gray-700' => $dim])>
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-6 w-6" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons[$card['icon']] ?? $icons['sparkles'] }}" />
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <h3 class="mb-1 text-base font-semibold text-gray-900 dark:text-gray-100">{{ $card['title'] }} <x-help :key="'showcase.'.$card['id']" /></h3>
                                <p class="mb-0 text-sm text-gray-600 dark:text-gray-400">{{ $card['body'] }}</p>
                            </div>
                        </div>

                        <div class="mt-4 flex flex-wrap items-center gap-2 text-sm">
                            @switch($card['state'])
                                @case('link')
                                    <a href="{{ $card['href'] }}" class="{{ $button }}" data-try>{{ __('showcase.try_it') }}</a>
                                    @foreach ($card['extra'] ?? [] as $extra)
                                        <a href="{{ $extra['href'] }}" class="text-indigo-600 underline hover:text-indigo-800 dark:text-indigo-400" data-try>{{ $extra['label'] }}</a>
                                    @endforeach
                                    @break
                                @case('action')
                                    <button type="button" class="{{ $button }}" data-try-action="{{ $card['action'] }}" {{ $card['action'] === 'help-chat' ? 'data-open-help-chat' : 'data-restart-tour' }}>{{ __('showcase.try_it') }}</button>
                                    @break
                                @case('locked')
                                    <span class="inline-flex items-center gap-1 text-gray-600 dark:text-gray-400" data-needs>
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd" /></svg>
                                        {{ $card['needs'] }}
                                    </span>
                                    @break
                                @case('missing')
                                    <span class="text-gray-500 dark:text-gray-400" data-missing>{{ $card['note'] }}</span>
                                    @break
                                @default
                                    @isset($card['code'])
                                        <code class="min-w-0 break-all rounded bg-gray-100 px-2 py-1 text-xs text-gray-800 dark:bg-gray-900 dark:text-gray-200">{{ $card['code'] }}</code>
                                        <button type="button" class="rounded border border-gray-300 px-2 py-1 text-xs text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-300" data-copy="{{ $card['code'] }}" data-copied="{{ __('showcase.copied') }}">{{ __('showcase.copy') }}</button>
                                    @endisset
                            @endswitch
                        </div>
                        @if (in_array($card['state'], ['link', 'info'], true) && isset($card['note']))
                            <p class="mt-2 mb-0 text-xs text-gray-500 dark:text-gray-400">{{ $card['note'] }}</p>
                        @endif
                    </li>
                @endforeach
                    </ul>
                </section>
            @endforeach
            @if ($unavailable !== [])
                <section class="mt-4 border-t border-gray-200 pt-4 dark:border-gray-700" data-showcase-locked>
                    <h2 class="mb-4 text-base font-semibold text-gray-900 dark:text-gray-100">{{ __('showcase.not_available_with_your_account') }}</h2>
                    @foreach (\App\Support\Showcase\ShowcaseCards::grouped($unavailable) as $group)
                        <h3 class="mb-2 text-sm font-semibold text-gray-700 dark:text-gray-300">{{ __('showcase.category_'.$group['category']) }}</h3>
                        <ul class="mb-6 list-none ps-0 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-category="{{ $group['category'] }}">
                            @foreach ($group['cards'] as $card)
                                <li data-card="{{ $card['id'] }}" data-state="locked" class="flex flex-col rounded-lg border border-dashed border-gray-300 bg-gray-50 p-4 opacity-90 shadow-sm dark:border-gray-600 dark:bg-gray-900">
                                    <div class="flex items-start gap-3">
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gray-200 text-gray-400 dark:bg-gray-700">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-6 w-6" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons[$card['icon']] ?? $icons['sparkles'] }}" />
                                            </svg>
                                        </span>
                                        <div class="min-w-0">
                                            <h4 class="mb-1 text-base font-semibold text-gray-900 dark:text-gray-100">{{ $card['title'] }}</h4>
                                            <p class="mb-0 text-sm text-gray-600 dark:text-gray-400">{{ $card['body'] }}</p>
                                        </div>
                                    </div>
                                    <p class="mt-4 mb-0 text-sm text-gray-600 dark:text-gray-400" data-needs>{{ $card['needs'] ?? '' }}</p>
                                </li>
                            @endforeach
                        </ul>
                    @endforeach
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
