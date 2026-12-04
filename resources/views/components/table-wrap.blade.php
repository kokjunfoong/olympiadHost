<div {{ $attributes->merge(['class' => 'overflow-x-auto scroll-cue']) }}>
    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-sm text-gray-800 dark:text-gray-200">{{ $slot }}</table>
</div>
