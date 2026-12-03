@props(['feature', 'name', 'labelClass' => 'text-gray-700 dark:text-gray-200'])

<livewire:ai-model-picker :feature="$feature" :name="$name" :label-class="$labelClass" :wire:key="$feature.'-'.$name" />
