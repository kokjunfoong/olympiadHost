<x-app-layout>
    <x-slot name="header">
        <h1 class="flex items-center justify-start mb-4 ml-4">
            <a href="{{ route('ai.settings') }}" class="text-white hover:text-gray-300 mr-4" style="font-size: 24px;">&lt;</a>
        </h1>
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('ai.ai_usage') }}</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="text-sm">
                @if ($chosenOnly)
                    Showing only calls with a model picked by a user. <a class="text-blue-600" href="{{ route('ai.usage') }}">{{ __('ai.show_all') }}</a>
                @else
                    <a class="text-blue-600" href="{{ route('ai.usage', ['chosen' => 1]) }}">{{ __('ai.only_calls_with_a_user') }}</a>
                @endif
            </div>
            <div class="bg-white shadow-sm sm:rounded-lg p-6 overflow-x-auto">
                <h3 class="font-semibold mb-2">{{ __('ai.totals') }}</h3>
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead><tr class="text-left text-xs uppercase text-gray-500">
                        <th class="px-3 py-2">{{ __('ai.feature') }}</th><th class="px-3 py-2">{{ __('ai.provider') }}</th><th class="px-3 py-2">{{ __('ai.model') }}</th>
                        <th class="px-3 py-2">{{ __('ai.calls') }}</th><th class="px-3 py-2">{{ __('ai.failed') }} <x-help key="ai.usage_failed" /></th>
                        <th class="px-3 py-2">{{ __('ai.input_tokens') }} <x-help key="ai.usage_tokens" /></th><th class="px-3 py-2">{{ __('ai.output_tokens') }}</th><th class="px-3 py-2">{{ __('ai.est_cost_usd') }} <x-help key="ai.usage_cost" /></th>
                    </tr></thead>
                    <tbody>
                        @foreach ($totals as $t)
                            <tr>
                                <td class="px-3 py-2">{{ $t->feature }}</td><td class="px-3 py-2">{{ $t->provider }}</td><td class="px-3 py-2">{{ $t->model }}</td>
                                <td class="px-3 py-2">{{ $t->calls }}</td><td class="px-3 py-2">{{ $t->failures }}</td>
                                <td class="px-3 py-2">{{ $t->input_tokens }}</td><td class="px-3 py-2">{{ $t->output_tokens }}</td>
                                <td class="px-3 py-2">{{ number_format($t->cost, 4) }}</td>
                            </tr>
                        @endforeach
                        <tr class="font-semibold border-t">
                            <td class="px-3 py-2" colspan="3">{{ __('ai.total') }}</td>
                            <td class="px-3 py-2">{{ $grand->calls }}</td><td class="px-3 py-2">{{ $grand->failures }}</td>
                            <td class="px-3 py-2">{{ $grand->input_tokens }}</td><td class="px-3 py-2">{{ $grand->output_tokens }}</td>
                            <td class="px-3 py-2">{{ number_format($grand->cost, 4) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="bg-white shadow-sm sm:rounded-lg p-6 overflow-x-auto">
                <h3 class="font-semibold mb-2">{{ __('ai.recent_calls') }}</h3>
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead><tr class="text-left text-xs uppercase text-gray-500">
                        <th class="px-3 py-2">{{ __('ai.when') }}</th><th class="px-3 py-2">{{ __('ai.feature') }}</th><th class="px-3 py-2">{{ __('ai.provider_model') }}</th>
                        <th class="px-3 py-2">{{ __('ai.tokens_in_out') }}</th><th class="px-3 py-2">{{ __('ai.ms') }} <x-help key="ai.usage_ms" /></th><th class="px-3 py-2">{{ __('ai.result') }}</th><th class="px-3 py-2">{{ __('ai.user') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($logs as $l)
                            <tr>
                                <td class="px-3 py-2">{{ $l->created_at }}</td><td class="px-3 py-2">{{ $l->feature }}</td>
                                <td class="px-3 py-2">{{ $l->provider }} / {{ $l->model }}{{ $l->is_fallback ? ' (fallback)' : '' }}{{ $l->chosen_by_user ? ' (user pick)' : '' }}</td>
                                <td class="px-3 py-2">{{ $l->input_tokens }} / {{ $l->output_tokens }}</td><td class="px-3 py-2">{{ $l->duration_ms }}</td>
                                <td class="px-3 py-2">{{ $l->success ? 'ok' : 'failed: '.$l->error }}</td><td class="px-3 py-2">{{ $l->user_id }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                {{ $logs->links() }}
            </div>
        </div>
    </div>
</x-app-layout>
