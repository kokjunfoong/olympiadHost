<!-- resources/views/livewire/poll-form.blade.php -->

<div class="p-6 bg-white border-b border-gray-200 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-200">
    <form wire:submit.prevent="submitForm">

        <!-- Title field -->
        <div class="mb-4">
            <label for="title" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('voting.title') }}</label>
            <input type="text" wire:model="title" id="title" class="@error('title') border-red-500 @enderror form-input rounded-md shadow-sm mt-1 w-full"
                required autofocus />
<x-input-error :messages="$errors->get('title')" class="mt-1" />
        </div>

        <!-- Description field -->
        <div class="mb-4">
            <label for="description" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('voting.description') }}</label>
            <textarea wire:model="description" id="description" class="@error('description') border-red-500 @enderror form-textarea rounded-md shadow-sm mt-1 w-full"
                rows="3" required></textarea>
<x-input-error :messages="$errors->get('description')" class="mt-1" />
        </div>

        <!-- End Time field -->
        <div class="mb-4">
            <label for="end_time" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('voting.end_time_minutes') }}</label> <x-help key="voting.end_time" />
            <input type="number" wire:model="end_time" id="end_time"
                class="@error('end_time') border-red-500 @enderror form-input rounded-md shadow-sm mt-1 w-full" required />
<x-input-error :messages="$errors->get('end_time')" class="mt-1" />
        </div>

        <!-- State field -->
        <div class="mb-4">
            <label for="state" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('voting.state') }}</label> <x-help key="voting.state" />
            <select wire:model="state" id="state" class="@error('state') border-red-500 @enderror form-select rounded-md shadow-sm mt-1 w-full" required>
                <option>{{ __('voting.select_state') }}</option>
                <option value="live">{{ __('voting.live') }}</option>
                <option value="draft">{{ __('voting.draft') }}</option>
                <option value="closed">{{ __('voting.closed') }}</option>
            </select>
<x-input-error :messages="$errors->get('state')" class="mt-1" />
        </div>

        <!-- Options -->
        <div id="options-container">
            @for ($i = 0; $i < $numOptions; $i++)
                <div class="option mb-4">
                    <input type="text" wire:model="options.{{ $i }}"
                        class="@error('options.'.$i) border-red-500 @enderror form-input rounded-md shadow-sm mt-1 w-full" placeholder="{{ __('voting.option_name') }}" required />
<x-input-error :messages="$errors->get('options.'.$i)" class="mt-1" />
                    <button type="button" class="btn-delete-option"
                        wire:click="removeOption({{ $i }})">{{ __('voting.delete') }}</button>
                </div>
            @endfor
        </div>
        <!-- Add Option button -->
        <button type="button" class="btn-add-option mb-4" wire:click="addOption">{{ __('voting.add_option') }}</button> <x-help key="voting.options" /> <br>

        <!-- Submit button -->
        <button type="submit" class="text-black font-semibold py-2 px-4 rounded-lg">{{ __('voting.create_poll') }}</button>
    </form>
</div>
