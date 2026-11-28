@props(['feature', 'name', 'labelClass' => 'text-gray-700 dark:text-gray-200'])
@php
    $allowed = app(\App\Ai\ModelAllowlist::class)->for($feature);
    $adapters = app(\App\Ai\ModelCatalog::class)->adapters();
    $label = fn ($row) => ($adapters[$row->provider]['label'] ?? $row->provider).' / '.$row->model;
@endphp
@if ($allowed->count() === 1)
    <input type="hidden" name="{{ $name }}" value="{{ $allowed->first()->provider.'|'.$allowed->first()->model }}">
@elseif ($allowed->count() > 1)
    <label class="text-sm inline-flex items-center gap-2 {{ $labelClass }}">
        <span>{{ __('ai.feature_model_label', ['feature' => config("ai.features.$feature.label")]) }}</span> <x-help key="ai.model_picker" />
        <select name="{{ $name }}" class="rounded border-gray-300 text-sm text-gray-900">
            @foreach ($allowed as $row)
                <option value="{{ $row->provider.'|'.$row->model }}" @selected($loop->first)>{{ $label($row) }}</option>
            @endforeach
        </select>
    </label>
@endif
