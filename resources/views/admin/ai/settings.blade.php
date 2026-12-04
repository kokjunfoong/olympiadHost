<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('ai.ai_settings')" :back="route('dashboard')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white shadow-sm sm:rounded-lg p-6 dark:bg-gray-800 dark:text-gray-200">
                <h3 class="font-semibold mb-2 flex items-center">{{ __('ai.providers') }} <x-help key="ai.providers" /></h3>
                <p class="text-sm text-gray-600 mb-2 dark:text-gray-300">{{ __('ai.api_keys_are_set_in') }}</p>
                <ul>
                    @foreach ($providers as $id => $label)
                        <li>{{ $label }}: <strong class="{{ $keys[$id] ? 'text-green-700' : 'text-red-700' }}">{{ $keys[$id] ? __('ai.key_set') : __('ai.key_missing') }}</strong></li>
                    @endforeach
                </ul>
                <a href="{{ route('ai.usage') }}" class="text-blue-600 hover:text-blue-900 mt-2 inline-block dark:text-blue-400">{{ __('ai.usage_and_cost') }}</a> <x-help key="ai.usage_link" />
                <a href="{{ route('ai.adapters') }}" class="text-blue-600 hover:text-blue-900 mt-2 ml-4 inline-block dark:text-blue-400">{{ __('ai.adapters_and_approved_models') }}</a>
            </div>

            @foreach ($features as $feature => $s)
                <div class="bg-white shadow-sm sm:rounded-lg p-6 dark:bg-gray-800 dark:text-gray-200">
                    <h3 class="font-semibold mb-1">{{ __('ai.feature_'.$feature) }}
                        <span class="text-xs text-gray-500 dark:text-gray-400">({{ $s->overridden ? __('ai.saved_override') : __('ai.defaults_from_config') }}) <x-help key="ai.overridden" /></span>
                    </h3>
                    <form method="POST" action="{{ route('ai.settings.update', $feature) }}" class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        @csrf
                        @method('PUT')
                        <label>{{ __('ai.provider') }} <x-help key="ai.provider" />
                            <select name="provider" class="block w-full border-gray-300 rounded dark:border-gray-600">
                                <option value="none" @selected($s->provider === 'none')>{{ __('ai.none_disabled') }}</option>
                                @foreach ($providers as $id => $label)
                                    <option value="{{ $id }}" @selected($s->provider === $id)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>{{ __('ai.model') }} <x-help key="ai.model" />
                            <input name="model" value="{{ $s->model }}" data-model-picker data-provider-field="provider" data-url="{{ route('ai.settings.models', '__P__') }}" data-other="{{ __('ai.model_other') }}" data-not-listed="{{ __('ai.model_not_listed') }}" data-failed="{{ __('ai.models_list_failed') }}" data-loading="{{ __('ai.models_loading') }}" class="block w-full border-gray-300 rounded dark:border-gray-600">
                        </label>
                        <label>{{ __('ai.temperature') }} <x-help key="ai.temperature" />
                            <input name="temperature" type="number" step="0.05" min="0" max="2" value="{{ $s->temperature }}" class="block w-full border-gray-300 rounded dark:border-gray-600">
                        </label>
                        <label>{{ __('ai.max_tokens') }} <x-help key="ai.max_tokens" />
                            <input name="max_tokens" type="number" min="1" max="32000" value="{{ $s->maxTokens }}" class="block w-full border-gray-300 rounded dark:border-gray-600">
                        </label>
                        <label>{{ __('ai.fallback_provider') }} <x-help key="ai.fallback_provider" />
                            <select name="fallback_provider" class="block w-full border-gray-300 rounded dark:border-gray-600">
                                <option value="none" @selected($s->fallbackProvider === 'none')>{{ __('ai.none') }}</option>
                                @foreach ($providers as $id => $label)
                                    <option value="{{ $id }}" @selected($s->fallbackProvider === $id)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>{{ __('ai.fallback_model') }} <x-help key="ai.fallback_model" />
                            <input name="fallback_model" value="{{ $s->fallbackModel }}" data-model-picker data-provider-field="fallback_provider" data-url="{{ route('ai.settings.models', '__P__') }}" data-other="{{ __('ai.model_other') }}" data-not-listed="{{ __('ai.model_not_listed') }}" data-failed="{{ __('ai.models_list_failed') }}" data-loading="{{ __('ai.models_loading') }}" class="block w-full border-gray-300 rounded dark:border-gray-600">
                        </label>
                        <div class="md:col-span-3">
                            <x-button variant="success" type="submit">{{ __('ai.save') }}</x-button> <x-help key="ai.save" />
                        </div>
                    </form>
                    @if ($s->overridden)
                        <form method="POST" action="{{ route('ai.settings.reset', $feature) }}" class="mt-2">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-red-600 hover:text-red-900">{{ __('ai.reset_to_defaults') }}</button> <x-help key="ai.reset" />
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
