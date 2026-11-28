@php
    $ckLanguage = ['zh_CN' => 'zh-cn'][app()->getLocale()] ?? app()->getLocale();
@endphp
@if ($ckLanguage !== 'en')
    <script src="https://cdn.ckeditor.com/ckeditor5/41.2.0/classic/translations/{{ $ckLanguage }}.js"></script>
@endif
<script nonce="{{ Vite::cspNonce() }}">window.ckLanguage = @js($ckLanguage);</script>
