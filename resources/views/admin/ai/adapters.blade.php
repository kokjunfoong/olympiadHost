<x-app-layout>
    <x-slot name="header">
        <h1 class="flex items-center justify-start mb-4 ml-4">
            <a href="{{ route('ai.settings') }}" class="text-white hover:text-gray-300 mr-4" style="font-size: 24px;">&lt;</a>
        </h1>
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">AI adapters and approved models</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('success'))<div class="bg-green-100 p-3 rounded">{{ session('success') }}</div>@endif
            @if ($errors->any())
                <div class="bg-red-100 p-3 rounded"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
            @endif

            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <h3 class="font-semibold mb-2">Adapters <x-help key="ai.adapters" /></h3>
                <p class="text-sm text-gray-600 mb-2">Users pick only from the models ticked below. A feature with none ticked uses its settings as before. Prices are USD per million tokens (input / output).</p>
                @foreach ($adapters as $adapter)
                    <div class="mb-2">
                        <strong>{{ $adapter['label'] }}</strong>
                        <span class="text-xs {{ $adapter['key_set'] ? 'text-green-700' : 'text-red-700' }}">{{ $adapter['key_set'] ? 'key set' : 'key missing' }}</span>
                        <ul class="text-sm ml-4 list-disc">
                            @foreach ($adapter['models'] as $m)
                                <li>{{ $m['name'] }} ({{ $m['id'] }}) - {{ $m['input'] !== null ? '$'.$m['input'].' / $'.$m['output'] : 'no price' }}
                                    @if ($m['custom'])
                                        @php($custom = \App\Models\AiCustomModel::where(['provider' => $adapter['id'], 'model' => $m['id']])->first())
                                        <form method="POST" action="{{ route('ai.adapters.models.destroy', $custom->id) }}" class="inline">
                                            @csrf @method('DELETE')
                                            <button class="text-red-600 text-xs">remove</button> <x-help key="ai.remove_model" />
                                        </form>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach

                <form method="POST" action="{{ route('ai.adapters.models.store') }}" class="mt-3 flex flex-wrap gap-3 items-end">
                    @csrf
                    <label class="text-sm">Adapter
                        <select name="provider" class="block rounded border-gray-300">
                            @foreach ($adapters as $adapter)<option value="{{ $adapter['id'] }}">{{ $adapter['label'] }}</option>@endforeach
                        </select>
                    </label>
                    <label class="text-sm">New model id <input name="model" required maxlength="100" class="block rounded border-gray-300" value="{{ old('model') }}"></label>
                    <label class="text-sm">Input price <x-help key="ai.model_price" /> <input name="input_price" type="number" step="0.0001" min="0" class="block rounded border-gray-300 w-28"></label>
                    <label class="text-sm">Output price <x-help key="ai.model_output_price" /> <input name="output_price" type="number" step="0.0001" min="0" class="block rounded border-gray-300 w-28"></label>
                    <label class="text-sm inline-flex items-center gap-1"><input type="checkbox" name="vision" value="1"> Reads images <x-help key="ai.model_vision" /></label>
                    <button class="bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">Add model</button> <x-help key="ai.add_model" />
                </form>
            </div>

            @foreach ($features as $feature => $f)
                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="font-semibold mb-2">{{ $f['label'] }}</h3>
                    <form method="POST" action="{{ route('ai.adapters.feature.update', $feature) }}">
                        @csrf @method('PUT')
                        <table class="text-sm">
                            <thead><tr class="text-left text-xs uppercase text-gray-500"><th class="px-3">Allowed <x-help key="ai.allowed_models" /></th><th class="px-3">Default <x-help key="ai.default_model" /></th><th class="px-3">Model</th></tr></thead>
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
                        <button class="mt-2 bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-4 rounded-lg">Save</button> <x-help key="ai.save_allowlist" />
                    </form>
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
