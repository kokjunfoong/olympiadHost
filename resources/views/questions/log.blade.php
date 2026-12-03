<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('questions.history') }} <x-help key="questions.log_operation" />
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
            <nav class="mb-4 flex gap-4 text-sm">
                <a href="{{ route('questions.editor', ['question' => $question->id]) }}" class="text-indigo-600 dark:text-indigo-400 hover:underline">{{ __('questions.editor') }}</a>
                <span class="font-semibold text-gray-800 dark:text-gray-200">{{ __('questions.history') }}</span>
            </nav>

            <p class="mb-6 text-lg font-semibold text-gray-800 dark:text-gray-200">{{ $question->title }}</p>

            @if (! empty($sinceDiff))
                <section data-since-diff="{{ $sinceDiff['since'] }}" class="mb-8 bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-4 dark:text-gray-200 space-y-4">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ __('questions.since_checked') }}</h3>
                    <div>
                        <h4 class="text-sm font-semibold mb-2">{{ __('questions.title_label') }}</h4>
                        <x-diff :old="$sinceDiff['then']['title']" :new="$sinceDiff['now']['title']" :html="false" />
                    </div>
                    <div>
                        <h4 class="text-sm font-semibold mb-2">{{ __('questions.content') }}</h4>
                        <x-diff :old="\App\Support\RichText::clean($sinceDiff['then']['content'])" :new="\App\Support\RichText::clean($sinceDiff['now']['content'])" />
                    </div>
                    <span data-since-diff-end></span>
                </section>
            @endif

            <div class="space-y-4">
                @forelse ($logs as $log)
                    @php($isTitle = $log->operation === 'title_update')
                    @php($isContent = ! $isTitle && ($log->original_content !== null || $log->updated_content !== null))
                    @php($opKey = 'questions.op_'.match ($log->operation) { 'create' => 'creation', 'delete' => 'deletion', default => $log->operation })
                    @php($badge = match ($log->operation) {
                        'creation', 'create' => 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200',
                        'deletion', 'delete' => 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200',
                        default => 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200',
                    })
                    <article class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-4 dark:text-gray-200">
                        <header class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm mb-3">
                            <span class="font-semibold text-gray-900 dark:text-gray-100">{{ $log->user?->name ?? __('questions.removed_user') }}</span>
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $badge }}">{{ \Illuminate\Support\Facades\Lang::has($opKey) ? __($opKey) : $log->operation }}</span>
                            <time datetime="{{ $log->created_at?->toIso8601String() }}" title="{{ $log->created_at }}" class="text-gray-500 dark:text-gray-400">{{ $log->created_at?->diffForHumans() }} · {{ $log->created_at }}</time>
                            @if ($isContent)
                                @php($d = \App\Support\TextDiff::diffHtml(\App\Support\RichText::clean($log->original_content), \App\Support\RichText::clean($log->updated_content)))
                                <span class="ml-auto font-mono text-xs"><span class="text-green-700 dark:text-green-400">+{{ $d['added'] }}</span> <span class="text-red-700 dark:text-red-400">−{{ $d['removed'] }}</span></span>
                            @endif
                        </header>
                        @if ($isTitle)
                            <p class="text-sm">{{ __('questions.title_label') }}: <del class="text-red-700 dark:text-red-400">{{ $log->original_content }}</del> → <ins class="text-green-700 dark:text-green-400 no-underline">{{ $log->updated_content }}</ins></p>
                        @elseif ($isContent)
                            <x-diff :old="\App\Support\RichText::clean($log->original_content)" :new="\App\Support\RichText::clean($log->updated_content)" />
                        @else
                            <p class="text-sm italic text-gray-500 dark:text-gray-400">{{ __('questions.no_content_recorded_for_this') }}</p>
                        @endif
                    </article>
                @empty
                    <p class="text-gray-500 dark:text-gray-400">{{ __('questions.no_history_yet') }}</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
