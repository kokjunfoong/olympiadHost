<x-app-layout>
    <x-slot name="header">
        <h1 class="flex items-center justify-start mb-4 ml-4">
            <a href="{{ route('dashboard') }}" class="text-white hover:text-gray-300 mr-4" style="font-size: 24px;">&lt;</a>
        </h1>
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">AI Settings</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <h3 class="font-semibold mb-2 flex items-center">Providers <x-help key="ai.providers" /></h3>
                <p class="text-sm text-gray-600 mb-2">API keys are set in the server .env file, never here.</p>
                <ul>
                    @foreach ($providers as $id => $label)
                        <li>{{ $label }}: <strong class="{{ $keys[$id] ? 'text-green-700' : 'text-red-700' }}">{{ $keys[$id] ? 'key set' : 'key missing' }}</strong></li>
                    @endforeach
                </ul>
                <a href="{{ route('ai.usage') }}" class="text-blue-600 hover:text-blue-900 mt-2 inline-block">Usage and cost</a> <x-help key="ai.usage_link" />
                <a href="{{ route('ai.adapters') }}" class="text-blue-600 hover:text-blue-900 mt-2 ml-4 inline-block">Adapters and approved models</a>
            </div>

            @foreach ($features as $feature => $s)
                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="font-semibold mb-1">{{ config("ai.features.$feature.label") }}
                        <span class="text-xs text-gray-500">({{ $s->overridden ? 'saved override' : 'defaults from config' }}) <x-help key="ai.overridden" /></span>
                    </h3>
                    <form method="POST" action="{{ route('ai.settings.update', $feature) }}" class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        @csrf
                        @method('PUT')
                        <label>Provider <x-help key="ai.provider" />
                            <select name="provider" class="block w-full border-gray-300 rounded">
                                <option value="none" @selected($s->provider === 'none')>none (disabled)</option>
                                @foreach ($providers as $id => $label)
                                    <option value="{{ $id }}" @selected($s->provider === $id)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Model <x-help key="ai.model" />
                            <input name="model" value="{{ $s->model }}" class="block w-full border-gray-300 rounded">
                        </label>
                        <label>Temperature <x-help key="ai.temperature" />
                            <input name="temperature" type="number" step="0.05" min="0" max="2" value="{{ $s->temperature }}" class="block w-full border-gray-300 rounded">
                        </label>
                        <label>Max tokens <x-help key="ai.max_tokens" />
                            <input name="max_tokens" type="number" min="1" max="32000" value="{{ $s->maxTokens }}" class="block w-full border-gray-300 rounded">
                        </label>
                        <label>Fallback provider <x-help key="ai.fallback_provider" />
                            <select name="fallback_provider" class="block w-full border-gray-300 rounded">
                                <option value="none" @selected($s->fallbackProvider === 'none')>none</option>
                                @foreach ($providers as $id => $label)
                                    <option value="{{ $id }}" @selected($s->fallbackProvider === $id)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Fallback model <x-help key="ai.fallback_model" />
                            <input name="fallback_model" value="{{ $s->fallbackModel }}" class="block w-full border-gray-300 rounded">
                        </label>
                        <div class="md:col-span-3">
                            <button type="submit" class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">Save</button> <x-help key="ai.save" />
                        </div>
                    </form>
                    @if ($s->overridden)
                        <form method="POST" action="{{ route('ai.settings.reset', $feature) }}" class="mt-2">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-red-600 hover:text-red-900">Reset to defaults</button> <x-help key="ai.reset" />
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
