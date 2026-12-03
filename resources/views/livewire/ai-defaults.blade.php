<div>
    @if ($rows !== [])
        <div class="p-4 sm:p-8 bg-white dark:bg-gray-800 shadow sm:rounded-lg dark:text-gray-200">
            <div class="max-w-xl">
                <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">{{ __('ai.ai_defaults') }}</h2>
                <p class="mt-1 mb-4 text-sm text-gray-600 dark:text-gray-400">{{ __('ai.ai_defaults_intro') }}</p>
                <ul class="space-y-3 text-sm">
                    @foreach ($rows as $row)
                        <li class="flex flex-wrap items-center justify-between gap-2" wire:key="ai-default-{{ $row['feature'] }}">
                            <span>
                                <span class="font-medium">{{ $row['label'] }}</span>
                                @if ($row['yours'])
                                    <span class="text-gray-600 dark:text-gray-300"> — {{ __('ai.your_default_model', ['model' => $row['yours']]) }}</span>
                                @elseif ($row['global'])
                                    <span class="text-gray-600 dark:text-gray-300"> — {{ __('ai.global_default_model', ['model' => $row['global']]) }}</span>
                                @elseif ($row['settings'])
                                    <span class="text-gray-600 dark:text-gray-300"> — {{ __('ai.global_default_settings', ['model' => $row['settings']]) }}</span>
                                @else
                                    <span class="text-gray-600 dark:text-gray-300"> — {{ __('ai.global_default_unset') }}</span>
                                @endif
                                @if ($row['stale'])
                                    <span class="block text-xs text-amber-800 dark:text-amber-200">{{ __('ai.default_no_longer_offered') }}</span>
                                @endif
                            </span>
                            @if ($row['yours'] || $row['stale'])
                                <button type="button" wire:click="clearDefault(@js($row['feature']))" class="text-xs text-gray-500 hover:text-gray-700 dark:text-gray-400">{{ __('ai.use_global_default') }}</button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif
</div>
