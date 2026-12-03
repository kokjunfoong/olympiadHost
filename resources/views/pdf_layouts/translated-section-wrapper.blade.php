@php
    $script = \App\Support\PdfFont::forLanguage($language ?? null, \App\Support\PdfFont::detect($items, $frontPages ?? [], $sectionTitle ?? $section->title, __('pdf.section_title', ['title' => '']), $header->content ?? '', $footer, empty($final) ? '' : __('pdf.final')));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
    {!! \App\Support\PdfFont::fontFace($script) !!}
        @page {
            margin: 150px 50px 100px 50px;
        }

        body {
            font-family: {!! \App\Support\PdfFont::family($script) !!};
            font-size: 10pt;
            color: #000;
        }

        header {
            position: fixed;
            top: -120px;
            left: 0;
            right: 0;
            height: 120px;
        }

        footer {
            position: fixed;
            bottom: -70px;
            left: 0;
            right: 0;
            height: 60px;
        }

        .content {
            margin-top: 20px;
        }

        .question-title {
            font-size: 16pt;
            font-weight: bold;
            margin-bottom: 12px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
        }

        table, th, td {
            border: 1px solid #000;
        }

        th, td {
            padding: 10px;
            text-align: left;
        }

        th {
            background-color: #f2f2f2;
        }

        tr:nth-child(even) {
            background-color: #fbfbfb;
        }

        .header-table {
    width: 100%;
    border-collapse: collapse;
    border: none;
    background: transparent;
}

.header-table td {
    vertical-align: top;
    padding: 0;
    border: none;
    background: transparent;
}

.header-image img {
    max-width: 150px;
    height: auto;
    display: block;
    border: none;
    background: transparent;
}

        .header-line {
            border-bottom: 2px solid #000;
            margin: 5px 0 10px 0;
        }

        .question-block {
            page-break-inside: avoid;
            margin-bottom: 20px;
        }

        .front-page {
            page-break-after: always;
        }

        .question-block.long {
            page-break-inside: auto;
        }
    </style>
</head>
<body>

<header>
    <table class="header-table">
        <tr>
            <td class="header-image" style="width: 160px;">
                @if ($header->image_path)
                    <img src="{{ public_path('storage/' . $header->image_path) }}" alt="{{ __('pdf.header_image_alt') }}">
                @endif
            </td>
            <td class="header-content">
                {!! \App\Support\RichText::clean($header->content) !!}
            </td>
        </tr>
    </table>
    <div class="header-line"></div>
</header>

<footer>
    <div class="header-line"></div>
    {!! \App\Support\RichText::clean($footer) !!}
</footer>

<div class="content">
    @if (! empty($final))
        <div style="font-weight: bold; border: 2px solid #000; display: inline-block; padding: 2px 8px;">{{ __('pdf.final') }}</div>
    @endif
    @foreach ($frontPages ?? [] as $page)
        <div class="front-page">
            <div class="question-title">{{ $page['title'] }}</div>
            {!! \App\Support\RichText::forPdf($page['content']) !!}
        </div>
    @endforeach
    @foreach ($items as $item)
        @include('pdf_layouts.question-block', [
            'sectionTitle' => $loop->first ? __('pdf.section_title', ['title' => $sectionTitle ?? $section->title]) : null,
            'title' => $item['title'],
            'content' => $item['content'],
            'long' => $item['long'],
        ])
    @endforeach
</div>

</body>
</html>
