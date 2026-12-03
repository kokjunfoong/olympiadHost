<form method="POST" action="{{ $action }}" class="mt-3 grid gap-3 sm:grid-cols-2">
    @csrf
    <input type="hidden" name="language" value="{{ $language }}">
    <div>
        <label class="block text-sm font-medium" for="{{ $prefix }}-english">{{ __('translation.glossary_english_term') }}</label>
        <input id="{{ $prefix }}-english" name="english_term" required maxlength="255" value="{{ old('english_term') }}" class="mt-1 w-full rounded border p-2 dark:bg-gray-700">
    </div>
    <div>
        <label class="block text-sm font-medium" for="{{ $prefix }}-translated">{{ __('translation.glossary_translated_term') }}</label>
        <input id="{{ $prefix }}-translated" name="translated_term" required maxlength="255" value="{{ old('translated_term') }}" class="mt-1 w-full rounded border p-2 dark:bg-gray-700">
    </div>
    <div class="sm:col-span-2">
        <label class="block text-sm font-medium" for="{{ $prefix }}-note">{{ __('translation.glossary_note_optional') }}</label>
        <input id="{{ $prefix }}-note" name="note" maxlength="2000" value="{{ old('note') }}" class="mt-1 w-full rounded border p-2 dark:bg-gray-700">
    </div>
    <div>
        <x-button variant="success" type="submit">{{ __('translation.glossary_save') }}</x-button>
    </div>
</form>
<form method="POST" action="{{ $importAction }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-center gap-3">
    @csrf
    <input type="hidden" name="language" value="{{ $language }}">
    <input id="{{ $prefix }}-file" type="file" name="file" accept=".csv,text/csv" required aria-label="{{ __('translation.glossary_import') }}">
    <x-button type="submit">{{ __('translation.glossary_import') }}</x-button>
    <x-help key="translation.glossary_import" />
</form>
