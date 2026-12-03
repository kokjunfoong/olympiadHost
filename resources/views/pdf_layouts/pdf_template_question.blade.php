@php
    $script = \App\Support\PdfFont::forLanguage($language ?? null, \App\Support\PdfFont::detect($title, $question->content, $question->image ?? '', empty($final) ? '' : __('pdf.final')));
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>{{ __('pdf.question_pdf') }}</title>
    <style>
    {!! \App\Support\PdfFont::fontFace($script) !!}
        body {
            font-family: {!! \App\Support\PdfFont::family($script) !!};
            font-size: 10pt;
            margin: 20px;
            line-height: 1;
            color: #000;
        }

        .question-title {
            font-size: 16pt;
            font-weight: bold;
            margin-bottom: 12px;
        }

        /* Simplified Table */
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
        }

        table,
        th,
        td {
            border: 1px solid #000;
        }

        th,
        td {
            padding: 10px;
            text-align: left;
        }

        th {
            background-color: #f2f2f2;
        }

        tr:nth-child(even) {
            background-color: #fbfbfb;
        }
    </style>
</head>

<body>
    @if (! empty($final))
        <div style="font-weight: bold; border: 2px solid #000; display: inline-block; padding: 2px 8px; margin-bottom: 8px;">{{ __('pdf.final') }}</div>
    @endif
    <div class="question-title">{{ $title }}</div>
    {!! \App\Support\RichText::clean($question->image ?? null) !!}
    {!! \App\Support\RichText::forPdf($question->content) !!}
</body>

</html>
