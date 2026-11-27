@auth
    @include('errors.unauthorized')
@else
    <h1>403 | {{ $exception->getMessage() ?: 'Forbidden' }}</h1>
@endauth
