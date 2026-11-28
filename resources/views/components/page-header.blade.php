@props(['title' => null, 'back' => null])
<div class="flex items-center gap-3">
    @if ($back)
        <a href="{{ $back }}" class="text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-100 text-2xl leading-none" aria-label="{{ __('nav.back') }}">&lsaquo;</a>
    @endif
    <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ $title ?? $slot }}</h2>
    @isset($actions)
        <div class="ml-auto flex items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
