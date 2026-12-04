<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('ai.ai_adapters_and_approved_models')" :back="route('ai.settings')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @if (session('success'))<div class="bg-green-100 p-3 rounded dark:bg-green-900 dark:text-gray-100">{{ session('success') }}</div>@endif
            @if ($errors->any())
                <div class="bg-red-100 p-3 rounded dark:bg-red-900 dark:text-gray-100"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
            @endif

            <div class="bg-white shadow-sm sm:rounded-lg p-6 dark:bg-gray-800 dark:text-gray-200">
                <h3 class="font-semibold mb-2">{{ __('ai.adapters') }} <x-help key="ai.adapters" /></h3>
                <p class="text-sm text-gray-600 mb-2 dark:text-gray-300">{{ __('ai.users_pick_only_from_the') }}</p>
                @foreach ($adapters as $adapter)
                    <div class="mb-2">
                        <strong>{{ $adapter['label'] }}</strong>
                        <span class="text-xs {{ $adapter['key_set'] ? 'text-green-700' : 'text-red-700' }}">{{ $adapter['key_set'] ? __('ai.key_set') : __('ai.key_missing') }}</span>
                        <ul class="text-sm ml-4 list-disc">
                            @foreach ($adapter['models'] as $m)
                                <li>{{ $m['name'] }} ({{ $m['id'] }}) - {{ $m['input'] !== null ? '$'.$m['input'].' / $'.$m['output'] : __('ai.no_price') }}
                                    @if ($m['custom'])
                                        @php($custom = \App\Models\AiCustomModel::where(['provider' => $adapter['id'], 'model' => $m['id']])->first())
                                        <form method="POST" action="{{ route('ai.adapters.models.destroy', $custom->id) }}" class="inline">
                                            @csrf @method('DELETE')
                                            <button class="text-red-600 text-xs">{{ __('ai.remove') }}</button> <x-help key="ai.remove_model" />
                                        </form>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach

                <form method="POST" action="{{ route('ai.adapters.models.store') }}" class="mt-3 flex flex-wrap gap-3 items-end">
                    @csrf
                    <label class="text-sm">{{ __('ai.adapter') }}
                        <select name="provider" class="block rounded border-gray-300 dark:border-gray-600">
                            @foreach ($adapters as $adapter)<option value="{{ $adapter['id'] }}">{{ $adapter['label'] }}</option>@endforeach
                        </select>
                    </label>
                    <label class="text-sm">{{ __('ai.new_model_id') }} <input name="model" required maxlength="100" data-model-picker data-provider-field="provider" data-url="{{ route('ai.settings.models', '__P__') }}" data-other="{{ __('ai.model_other') }}" data-not-listed="{{ __('ai.model_not_listed') }}" data-failed="{{ __('ai.models_list_failed') }}" data-loading="{{ __('ai.models_loading') }}" class="block rounded border-gray-300 dark:border-gray-600" value="{{ old('model') }}"></label>
                    <label class="text-sm">{{ __('ai.input_price') }} <x-help key="ai.model_price" /> <input name="input_price" type="number" step="0.0001" min="0" class="block rounded border-gray-300 w-28 dark:border-gray-600"></label>
                    <label class="text-sm">{{ __('ai.output_price') }} <x-help key="ai.model_output_price" /> <input name="output_price" type="number" step="0.0001" min="0" class="block rounded border-gray-300 w-28 dark:border-gray-600"></label>
                    <label class="text-sm inline-flex items-center gap-1"><input type="checkbox" name="vision" value="1"> {{ __('ai.reads_images') }} <x-help key="ai.model_vision" /></label>
                    <x-button type="submit" variant="success">{{ __('ai.add_model') }}</x-button> <x-help key="ai.add_model" />
                </form>
            </div>

            @foreach ($features as $feature => $f)
                <div class="bg-white shadow-sm sm:rounded-lg p-6 dark:bg-gray-800 dark:text-gray-200">
                    <h3 class="font-semibold mb-2">{{ $f['label'] }}</h3>
                    <form method="POST" action="{{ route('ai.adapters.feature.update', $feature) }}">
                        @csrf @method('PUT')
                        <div class="overflow-x-auto">
<table class="text-sm">
                            <thead><tr class="text-left text-xs uppercase text-gray-500 dark:text-gray-400"><th class="px-3">{{ __('ai.allowed') }} <x-help key="ai.allowed_models" /></th><th class="px-3">{{ __('ai.global_default') }} <x-help key="ai.default_model" /></th><th class="px-3">{{ __('ai.model') }}</th></tr></thead>
                            <tbody>
                                @foreach ($adapters as $adapter)
                                    @foreach ($adapter['models'] as $m)
                                        @php($key = $adapter['id'].'|'.$m['id'])
                                        @continue($f['vision'] && ! $m['vision'])
                                        <tr>
                                            <td class="px-3"><input type="checkbox" name="allowed[]" value="{{ $key }}" @checked($f['approved']->has($key))></td>
                                            <td class="px-3"><input type="radio" name="default" value="{{ $key }}" @checked($f['approved'][$key] ?? false)></td>
                                            <td class="px-3">{{ $adapter['label'] }} / {{ $m['id'] }}</td>
                                        </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
</div>
                        <x-button type="submit" variant="success" class="mt-2">{{ __('ai.save') }}</x-button> <x-help key="ai.save_allowlist" />
                    </form>
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
