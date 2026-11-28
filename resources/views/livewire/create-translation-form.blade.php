<div class="bg-gray-800 p-6 rounded-lg">
    <form wire:submit.prevent="submitForm">
        <!-- Error messages -->
        @if ($errors->any())
            <div class="mb-4">
                <ul class="list-disc list-inside text-red-500">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- Language field -->
        <div class="mb-4">
            <label for="language" class="block text-gray-300 text-sm font-bold mb-2">{{ __('common.language') }}</label> <x-help key="translation.new_language" />
            <input type="text" wire:model.defer="language" id="language"
                class="form-input bg-white text-black rounded-md shadow-sm mt-1 w-full dark:bg-gray-800" required />
        </div>

        <!-- Delegation field -->
        <div class="mb-4">
            <label for="delegation" class="block text-gray-300 text-sm font-bold mb-2">{{ __('common.delegation') }}</label> <x-help key="translation.new_delegation" />
            <select wire:model.defer="delegationId" id="delegation"
                class="form-select bg-gray-700 text-gray-300 rounded-md shadow-sm mt-1 w-full" required>
                <option value="">{{ __('common.select_delegation') }}</option>
                @foreach ($delegations as $delegation)
                    <option value={{ $delegation->id }}>{{ $delegation->label }}</option>
                @endforeach
            </select>
        </div>



        <!-- Submit button -->
        <x-button variant="primary" type="submit">{{ __('common.create_translation') }}</x-button>
    </form>
</div>
