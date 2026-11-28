<div {{ $attributes->merge(['class' => 'py-6 text-center']) }} data-empty-state>
    <p class="text-sm text-gray-600 dark:text-gray-300">{{ $slot }}</p>
    @if (isset($action) && trim((string) $action) !== '')<div class="mt-3">{{ $action }}</div>@endif
</div>
