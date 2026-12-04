<?php

use App\Livewire\Actions\Logout;
use Livewire\Volt\Component;

new class extends Component {
    /**
     * Log the current user out of the application.
     */
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

<nav x-data="{ open: false }" class="dark:bg-gray-800 border-b border-gray-100 dark:border-gray-700">
    <div class="w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex min-w-0">
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}" wire:navigate aria-label="{{ __('nav.dashboard') }}">
                        <x-application-logo class="block h-9 w-auto fill-current text-gray-800 dark:text-gray-200" />
                    </a>
                </div>

                <div class="hidden xl:-my-px xl:ms-6 xl:flex xl:gap-x-3 2xl:ms-8 2xl:gap-x-5">
                    <x-nav-link data-tour="nav-showcase" :href="route('showcase')" :active="request()->routeIs('showcase')" wire:navigate>
                        {{ __('nav.showcase') }}
                    </x-nav-link>
                    <x-nav-link data-tour="nav-dashboard" :href="route('dashboard')" :active="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('nav.dashboard') }}
                    </x-nav-link>
                    <x-nav-link data-tour="nav-comments" :href="route('comments')" :active="request()->routeIs('comments')" wire:navigate>
                        {{ __('nav.comments') }}
                    </x-nav-link>
                    <x-nav-link data-tour="nav-voting" :href="route('voting.index')" :active="request()->routeIs('voting*')" wire:navigate>
                        {{ __('nav.voting') }}
                    </x-nav-link>
                    <x-nav-link data-tour="nav-translations" :href="route('translation.index')" :active="request()->routeIs('translation*')" wire:navigate>
                        {{ __('nav.translations') }}
                    </x-nav-link>
                    <x-nav-link data-tour="nav-submissions" :href="route('submissions.index')" :active="request()->routeIs('submissions*')" wire:navigate>
                        {{ __('nav.submissions') }}
                    </x-nav-link>
                    <x-nav-link data-tour="nav-moderation" :href="route('moderation.index')" :active="request()->routeIs('moderation*')" wire:navigate>
                        {{ __('nav.moderation') }}
                    </x-nav-link>
                    <x-nav-link data-tour="nav-results" :href="route('results.index')" :active="request()->routeIs('results*')" wire:navigate>
                        {{ __('nav.results') }}
                    </x-nav-link>
                    <x-nav-link data-tour="nav-downloads" :href="route('downloads.translations')" :active="request()->routeIs('downloads*')" wire:navigate>
                        {{ __('nav.downloads') }}
                    </x-nav-link>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-1 sm:gap-2 ms-3">
                @if (\App\Livewire\HelpChat::visibleTo(auth()->user()))
                    <div class="flex items-center" data-tour="help">
                        <livewire:help-chat :page="request()->route()?->getName()" />
                    </div>
                @endif

                <div class="hidden xl:flex xl:items-center">
                    <x-dropdown align="right" width="48">
                        <x-slot name="trigger">
                            <button data-tour="profile"
                                class="inline-flex items-center whitespace-nowrap px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 dark:text-gray-400 bg-white dark:bg-gray-800 hover:text-gray-700 dark:hover:text-gray-300 focus:outline-none transition ease-in-out duration-150">
                                <div x-data="{{ json_encode(['name' => auth()->user()->name]) }}" x-text="name"
                                    x-on:profile-updated.window="name = $event.detail.name"></div>

                                <div class="ms-1">
                                    <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg"
                                        viewBox="0 0 20 20">
                                        <path fill-rule="evenodd"
                                            d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                            clip-rule="evenodd" />
                                    </svg>
                                </div>
                            </button>
                        </x-slot>

                        <x-slot name="content">
                            <div class="px-4 py-2"><x-locale-picker /></div>

                            <x-dropdown-link :href="route('profile')" wire:navigate>
                                {{ __('nav.profile') }}
                            </x-dropdown-link>

                            <button type="button" @click="$dispatch('tour-restart')" class="w-full text-start">
                                <x-dropdown-link>
                                    {{ __('nav.restart_tour') }}
                                </x-dropdown-link>
                            </button>

                            <button wire:click="logout" class="w-full text-start">
                                <x-dropdown-link>
                                    {{ __('nav.log_out') }}
                                </x-dropdown-link>
                            </button>
                        </x-slot>
                    </x-dropdown>
                </div>

                <div class="-me-2 flex items-center xl:hidden">
                    <button data-tour="menu" @click="open = ! open" aria-label="{{ __('nav.menu') }}" :aria-expanded="open.toString()"
                        class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 dark:text-gray-500 hover:text-gray-500 dark:hover:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-900 focus:outline-none focus:bg-gray-100 dark:focus:bg-gray-900 focus:text-gray-500 dark:focus:text-gray-400 transition duration-150 ease-in-out">
                        <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                            <path :class="{ 'hidden': open, 'inline-flex': !open }" class="inline-flex"
                                stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M4 6h16M4 12h16M4 18h16" />
                            <path :class="{ 'hidden': !open, 'inline-flex': open }" class="hidden"
                                stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div :class="{ 'block': open, 'hidden': !open }" class="hidden xl:hidden">
        <div class="pt-2 pb-3 space-y-1">
                <x-responsive-nav-link data-tour="nav-showcase" :href="route('showcase')" :active="request()->routeIs('showcase')" wire:navigate>
                    {{ __('nav.showcase') }}
                </x-responsive-nav-link>
                <x-responsive-nav-link data-tour="nav-dashboard" :href="route('dashboard')" :active="request()->routeIs('dashboard')" wire:navigate>
                    {{ __('nav.dashboard') }}
                </x-responsive-nav-link>
                <x-responsive-nav-link data-tour="nav-comments" :href="route('comments')" :active="request()->routeIs('comments')" wire:navigate>
                    {{ __('nav.comments') }}
                </x-responsive-nav-link>
                <x-responsive-nav-link data-tour="nav-voting" :href="route('voting.index')" :active="request()->routeIs('voting*')" wire:navigate>
                    {{ __('nav.voting') }}
                </x-responsive-nav-link>
                <x-responsive-nav-link data-tour="nav-translations" :href="route('translation.index')" :active="request()->routeIs('translation*')" wire:navigate>
                    {{ __('nav.translations') }}
                </x-responsive-nav-link>
                <x-responsive-nav-link data-tour="nav-submissions" :href="route('submissions.index')" :active="request()->routeIs('submissions*')" wire:navigate>
                    {{ __('nav.submissions') }}
                </x-responsive-nav-link>
                <x-responsive-nav-link data-tour="nav-moderation" :href="route('moderation.index')" :active="request()->routeIs('moderation*')" wire:navigate>
                    {{ __('nav.moderation') }}
                </x-responsive-nav-link>
                <x-responsive-nav-link data-tour="nav-results" :href="route('results.index')" :active="request()->routeIs('results*')" wire:navigate>
                    {{ __('nav.results') }}
                </x-responsive-nav-link>
                <x-responsive-nav-link data-tour="nav-downloads" :href="route('downloads.translations')" :active="request()->routeIs('downloads*')" wire:navigate>
                    {{ __('nav.downloads') }}
                </x-responsive-nav-link>
        </div>

        <div class="pt-4 pb-1 border-t border-gray-200 dark:border-gray-600">
            <div class="px-4">
                <div class="font-medium text-base text-gray-800 dark:text-gray-200" x-data="{{ json_encode(['name' => auth()->user()->name]) }}"
                    x-text="name" x-on:profile-updated.window="name = $event.detail.name"></div>
                <div class="font-medium text-sm text-gray-500 dark:text-gray-400">{{ auth()->user()->email }}</div>
            </div>

            <div class="mt-3 space-y-1">
                <div class="px-4 py-2"><x-locale-picker /></div>

                <x-responsive-nav-link :href="route('profile')" wire:navigate>
                    {{ __('nav.profile') }}
                </x-responsive-nav-link>

                <button type="button" @click="$dispatch('tour-restart')" class="w-full text-start">
                    <x-responsive-nav-link>
                        {{ __('nav.restart_tour') }}
                    </x-responsive-nav-link>
                </button>

                <button wire:click="logout" class="w-full text-start">
                    <x-responsive-nav-link>
                        {{ __('nav.log_out') }}
                    </x-responsive-nav-link>
                </button>
            </div>
        </div>
    </div>
</nav>
