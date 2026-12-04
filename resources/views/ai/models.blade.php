<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('common.ai_models') }} <x-help key="ai.models_catalog" /></h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white shadow-sm sm:rounded-lg p-6 text-sm text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                {{ __('common.the_host_approves_which_models') }}
            </div>

            @foreach ($adapters as $adapter)
                <div class="bg-white shadow-sm sm:rounded-lg p-6 dark:bg-gray-800 dark:text-gray-200">
                    <h3 class="font-semibold mb-2">{{ $adapter['label'] }}
                        <span class="text-xs {{ $adapter['key_set'] ? 'text-green-700' : 'text-red-700' }}">{{ $adapter['key_set'] ? __('ai.available') : __('ai.not_set_up') }}</span>
                    </h3>
                    @if ($adapter['models'] === [])
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('common.no_models_listed') }}</p>
                    @else
                        <div class="overflow-x-auto">
<table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                            <thead><tr class="text-left text-xs uppercase text-gray-500 dark:text-gray-400">
                                <th class="px-3 py-2">{{ __('common.model') }}</th><th class="px-3 py-2">{{ __('common.notes') }}</th>
                                <th class="px-3 py-2">{{ __('common.input') }}</th><th class="px-3 py-2">{{ __('common.output') }}</th>
                                @foreach ($features as $f)<th class="px-3 py-2">{{ $f['label'] }}</th>@endforeach
                            </tr></thead>
                            <tbody>
                                @foreach ($adapter['models'] as $m)
                                    <tr>
                                        <td class="px-3 py-2">{{ $m['name'] }}<div class="text-xs text-gray-500 dark:text-gray-400">{{ $m['id'] }}</div></td>
                                        <td class="px-3 py-2">{{ $m['note'] }}</td>
                                        <td class="px-3 py-2">{{ $m['input'] !== null ? '$'.number_format($m['input'], 2) : __('ai.price_na') }}</td>
                                        <td class="px-3 py-2">{{ $m['output'] !== null ? '$'.number_format($m['output'], 2) : __('ai.price_na') }}</td>
                                        @foreach ($features as $f)
                                            @php($key = $adapter['id'].'|'.$m['id'])
                                            <td class="px-3 py-2">{{ $f['approved']->has($key) ? ($f['approved'][$key] ? __('ai.global_default') : __('ai.allowed')) : '-' }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
</div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
