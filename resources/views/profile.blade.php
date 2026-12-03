<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('auth.profile')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="p-4 sm:p-8 bg-white dark:bg-gray-800 shadow sm:rounded-lg dark:text-gray-200">
                <div class="max-w-xl">
                    <livewire:profile.update-profile-information-form />
                </div>
            </div>

            <div class="p-4 sm:p-8 bg-white dark:bg-gray-800 shadow sm:rounded-lg dark:text-gray-200">
                <div class="max-w-xl">
                    <livewire:profile.update-password-form />
                </div>
            </div>

            @if (! auth()->user()->ai_disabled && ! \App\Support\GuestSession::active())
                <livewire:ai-defaults />
            @endif

            @if (\App\Livewire\AiKeys::visibleTo(auth()->user()))
                <livewire:ai-keys />
            @endif

            <div class="p-4 sm:p-8 bg-white dark:bg-gray-800 shadow sm:rounded-lg dark:text-gray-200">
                <div class="max-w-xl">
                    <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">{{ __('auth.guided_tour') }}</h2>
                    <p class="mt-1 mb-4 text-sm text-gray-600 dark:text-gray-400">{{ __('auth.see_the_short_walk_through') }}</p>
                    <x-secondary-button type="button" x-data @click="$dispatch('tour-restart')">{{ __('auth.restart_tour') }}</x-secondary-button>
                </div>
            </div>

            <div class="p-4 sm:p-8 bg-white dark:bg-gray-800 shadow sm:rounded-lg dark:text-gray-200">
                <div class="max-w-xl">
                    <livewire:profile.delete-user-form />
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
