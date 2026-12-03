<div class="p-4 sm:p-8 bg-white dark:bg-gray-800 shadow sm:rounded-lg dark:text-gray-200">
    <section class="max-w-xl">
        <header>
            <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">{{ __('ai.own_keys') }}</h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ __('ai.own_keys_intro') }}</p>
        </header>

        @if ($rows === [])
            <p class="mt-4 text-sm text-gray-600 dark:text-gray-400">{{ __('ai.own_key_none') }}</p>
        @else
            <ul class="mt-4 space-y-3 text-sm p-0 list-none">
                @foreach ($rows as $row)
                    <li class="flex flex-wrap items-center justify-between gap-2" wire:key="ai-key-{{ $row['provider'] }}">
                        <span>
                            <span class="font-medium">{{ $row['label'] }}</span>
                            <span class="text-gray-600 dark:text-gray-300"> — {{ __('ai.own_key_ending', ['last' => $row['last_four']]) }}</span>
                        </span>
                        <x-danger-button type="button" wire:click="delete('{{ $row['provider'] }}')">{{ __('ai.own_key_delete') }}</x-danger-button>
                    </li>
                @endforeach
            </ul>
        @endif

        <form wire:submit="save" class="mt-6 space-y-6">
            <div>
                <x-input-label for="ai_key_provider" :value="__('ai.own_key_provider')" />
                <select wire:model="provider" id="ai_key_provider" name="provider" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                    <option value="">{{ __('ai.own_key_choose') }}</option>
                    @foreach ($providers as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('provider')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="ai_key_value" :value="__('ai.own_key_value')" />
                <x-text-input wire:model="apiKey" id="ai_key_value" name="api_key" type="password" class="mt-1 block w-full" autocomplete="off" />
                <x-input-error :messages="$errors->get('apiKey')" class="mt-2" />
            </div>

            <div class="flex items-center gap-4">
                <x-primary-button>{{ __('ai.own_key_save') }}</x-primary-button>
                @if ($status)
                    <p class="text-sm text-gray-600 dark:text-gray-400" role="status">{{ $status }}</p>
                @endif
            </div>
        </form>
    </section>
</div>
