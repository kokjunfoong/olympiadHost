@if (\App\Support\BusyNotice::active())
    <div role="status" class="w-full bg-amber-100 px-4 py-2 text-center text-sm text-amber-900 dark:bg-amber-900 dark:text-amber-100">
        {{ __('common.busy_notice') }}
    </div>
@endif
