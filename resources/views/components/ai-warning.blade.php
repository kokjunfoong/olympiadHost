<div role="alert" data-ai-warning class="my-3 flex w-full max-w-full items-start gap-3 rounded-lg border-2 border-red-700 bg-red-100 px-3 py-3 text-red-950 sm:px-4">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="mt-0.5 h-6 w-6 shrink-0 text-red-700" aria-hidden="true">
        <path fill-rule="evenodd" d="M9.401 3.003c1.155-2 4.043-2 5.197 0l7.355 12.748c1.154 2-.29 4.5-2.599 4.5H4.645c-2.309 0-3.752-2.5-2.598-4.5L9.4 3.003ZM12 8.25a.75.75 0 0 1 .75.75v3.75a.75.75 0 0 1-1.5 0V9a.75.75 0 0 1 .75-.75Zm0 8.25a.75.75 0 1 0 0-1.5.75.75 0 0 0 0 1.5Z" clip-rule="evenodd" />
    </svg>
    <div class="min-w-0">
        <p class="mb-0 text-sm font-bold leading-snug sm:text-base">{{ __('ai.warning') }}</p>
        @if (app()->getLocale() !== 'en')
            <p class="mb-0 mt-2 text-sm font-bold leading-snug sm:text-base" data-ai-warning-translated>{{ __('ai.warning_translated') }}</p>
        @endif
    </div>
</div>
