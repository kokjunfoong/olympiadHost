<div>
    @php
        $suffix = function (string $key) use ($userKey, $globalKey): string {
            $parts = [];
            if ($userKey !== null && $key === $userKey) {
                $parts[] = __('ai.your_default');
            }
            if ($globalKey !== null && $key === $globalKey) {
                $parts[] = __('ai.global_default');
            }

            return $parts === [] ? '' : ' ('.implode(', ', $parts).')';
        };
    @endphp
    @if ($stale)
        <p class="text-xs text-amber-800 dark:text-amber-200">{{ __('ai.default_no_longer_offered') }}</p>
    @endif
    @if ($allowed->count() === 1)
        <input type="hidden" name="{{ $name }}" value="{{ $allowed->first()->provider.'|'.$allowed->first()->model }}">
        <p class="text-sm {{ $labelClass }}">{{ $labels[$allowed->first()->provider.'|'.$allowed->first()->model] }}{{ $suffix($allowed->first()->provider.'|'.$allowed->first()->model) }}</p>
    @elseif ($allowed->count() > 1)
        <label class="text-sm inline-flex max-w-full flex-wrap items-center gap-2 {{ $labelClass }}">
            <span>{{ __('ai.feature_model_label', ['feature' => __('ai.feature_'.$feature)]) }}</span> <x-help key="ai.model_picker" />
            <select name="{{ $name }}" wire:model="choice" class="min-w-0 max-w-full rounded border-gray-300 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                @foreach ($allowed as $row)
                    @php($key = $row->provider.'|'.$row->model)
                    <option value="{{ $key }}" @selected($key === $choice)>{{ $labels[$key] }}{{ $suffix($key) }}</option>
                @endforeach
            </select>
        </label>
    @endif
    @if ($canSetDefault)
        <span class="inline-flex flex-wrap items-center gap-2">
            <button type="button" wire:click="setDefault" class="rounded border border-gray-300 px-2 py-1 text-xs text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">{{ __('ai.set_as_my_default') }}</button>
            <button type="button" wire:click="clearDefault" class="text-xs text-gray-500 hover:text-gray-700 dark:text-gray-400">{{ __('ai.use_global_default') }}</button>
        </span>
        @if ($notice)
            <p class="text-xs text-green-700 dark:text-green-300">{{ $notice }}</p>
        @endif
    @endif
</div>
