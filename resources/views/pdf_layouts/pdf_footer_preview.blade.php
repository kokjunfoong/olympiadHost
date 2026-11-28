<!DOCTYPE html>
<html>
<head>
    <style>
        .footer-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        .footer-table td {
            vertical-align: top;
            padding: 10px;
        }

        .footer-line {
            border-bottom: 2px solid #000;
            margin-top: 5px;
        }

        .footer-image img {
            max-width: 150px;
            height: auto;
            display: block;
        }
    </style>
</head>
<body>
    <table class="footer-table">
        <tr>
            <td class="footer-image" style="width: 160px;">
                @if ($footer->image_path)
                    <img src="{{ public_path('storage/' . $footer->image_path) }}" alt="{{ __('pdf.footer_image_alt') }}">
                @endif
            </td>
            <td class="footer-content">
                {!! \App\Support\RichText::clean($footer->content) !!}
            </td>
        </tr>
    </table>
    <div class="footer-line"></div>
</body>
</html>
