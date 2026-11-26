<div>
    <h2>Section: {!! $section->title !!}</h2>
    @foreach($questions as $question)
        <div style="margin-bottom: 20px;">
            {!! $question->title !!}
            {!! $question->content !!}
        </div>
    @endforeach
</div>
