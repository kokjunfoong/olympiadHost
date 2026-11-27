@auth
    {{-- Livewire calls render this without the web group's shared error bag. --}}
    @php(view()->share('errors', $errors ?? new \Illuminate\Support\ViewErrorBag))
    @include('errors.unauthorized')
@else
    <h1>403 | {{ $exception->getMessage() ?: 'Forbidden' }}</h1>
@endauth
