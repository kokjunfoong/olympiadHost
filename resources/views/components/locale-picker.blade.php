<form method="POST" action="{{ route('locale.update') }}" class="flex flex-wrap items-center gap-1 text-xs" aria-label="{{ __('common.language') }}">
    @csrf
    @foreach (config('olym.locales') as $code => $name)
        <button type="submit" name="locale" value="{{ $code }}" lang="{{ str_replace('_', '-', $code) }}"
            @class([
                'rounded px-2 py-1 border',
                'bg-indigo-600 border-indigo-600 text-white' => app()->getLocale() === $code,
                'border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700' => app()->getLocale() !== $code,
            ])
            @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $name }}</button>
    @endforeach
</form>
