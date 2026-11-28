<!DOCTYPE html>
<html>
<head>
    <style>
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        .header-table td {
            vertical-align: top;
            padding: 10px;
        }

        .header-line {
            border-bottom: 2px solid #000;
            margin-top: 5px;
        }

        .header-image img {
            max-width: 150px;
            height: auto;
            display: block;
        }
    </style>
</head>
<body>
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
</body>
</html>
