@props(['variant' => 'primary', 'href' => null])
@php
    $base = 'inline-flex items-center justify-center px-4 py-2 rounded-md font-semibold text-sm border focus:outline-none focus:ring-2 focus:ring-offset-2 dark:focus:ring-offset-gray-800 transition ease-in-out duration-150';
    $variants = [
        'primary' => 'bg-indigo-600 border-transparent text-white hover:bg-indigo-500 focus:ring-indigo-500',
        'secondary' => 'bg-white dark:bg-gray-800 border-gray-300 dark:border-gray-500 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 focus:ring-indigo-500',
        'danger' => 'bg-red-600 border-transparent text-white hover:bg-red-500 focus:ring-red-500',
        'success' => 'bg-green-700 border-transparent text-white hover:bg-green-600 focus:ring-green-500',
    ];
    $classes = $base.' '.($variants[$variant] ?? $variants['primary']);
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'button', 'class' => $classes]) }}>{{ $slot }}</button>
@endif
