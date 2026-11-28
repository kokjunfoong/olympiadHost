@php($student ??= null)
<div class="mb-4">
    <label for="delegation_id" class="font-semibold text-2xl text-gray-800 dark:text-gray-200 mb-2 block">{{ __('students.delegation') }}</label>
    <select id="delegation_id" name="delegation_id" class="form-select w-full @error('delegation_id') border-red-500 @enderror" required @disabled($student)>
        @unless($student)<option value="">{{ __('students.select_a_delegation') }}</option>@endunless
        @foreach($delegations as $delegation)
            <option value="{{ $delegation->id }}" @selected(old('delegation_id', $student?->delegation_id ?? ($delegations->count() === 1 ? $delegation->id : null)) == $delegation->id)>{{ $delegation->label }}</option>
        @endforeach
    </select>
    @error('delegation_id')<p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
</div>
@foreach([['name', __('students.name'), 'text', 'required'], ['age', __('students.age_range'), 'number', ''], ['school', __('students.school'), 'text', ''], ['country', __('students.country_hint'), 'text', '']] as [$field, $label, $type, $req])
    <div class="mb-4">
        <label for="{{ $field }}" class="font-semibold text-2xl text-gray-800 dark:text-gray-200 mb-2 block">{{ $label }}</label>
        <input id="{{ $field }}" type="{{ $type }}" name="{{ $field }}" class="form-input w-full @error($field) border-red-500 @enderror" value="{{ old($field, $student?->$field) }}" {{ $req }} @if($field === 'age') min="10" max="25" @endif @if($field === 'country') maxlength="3" @endif>
        @error($field)<p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
    </div>
@endforeach
<p class="text-xs text-gray-500 mb-4 dark:text-gray-400">{{ __('students.demo_site_use_made_up') }}</p>
