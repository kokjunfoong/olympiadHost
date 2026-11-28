<div class="question-block{{ ! empty($long) ? ' long' : '' }}">
    @if (! empty($sectionTitle))
        <h2>{{ $sectionTitle }}</h2>
    @endif
    <div class="question-title">{{ $title }}</div>
    {!! \App\Support\RichText::forPdf($content) !!}
</div>
