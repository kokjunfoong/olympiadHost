<div>
    <h2>{{ __('pdf.section_title', ['title' => $section->title]) }}</h2>
    @foreach($questions as $question)
        <div style="margin-bottom: 20px;">
            {{ $question->title }}
            {!! \App\Support\RichText::clean($question->content) !!}
        </div>
    @endforeach
</div>
