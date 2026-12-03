DroidSansFallbackSubset.ttf: DroidSansFallbackFull.ttf (Android Open Source Project, Apache License 2.0)
reduced to ASCII, CJK punctuation, full-width forms and the 7,000 GB2312 characters (about 1 MB) so
dompdf can print Simplified Chinese. Used for PDFs whose text has Chinese characters (and no kana); see app/Support/PdfFont.php.

NotoSansJP-Regular.ttf: Noto Sans JP 400 static TrueType (5.7 MB, full Japanese coverage; no Hangul), SIL Open
Font License 1.1, copyright Adobe (Source Han Sans / Noto Sans CJK). Taken from the npm package
@expo-google-fonts/noto-sans-jp 0.4.4 (400Regular/NotoSansJP_400Regular.ttf). Used by PDFs whose text contains
kana; one file serves normal and bold. The PDF font is chosen from the printed text, see app/Support/PdfFont.php;
dompdf font subsetting is on (config/dompdf.php) so a PDF embeds only the glyphs it uses.

NotoSansKR-Regular.ttf: Noto Sans KR 400 (SIL Open Font License 1.1, copyright Google / Adobe), from the npm package
@expo-google-fonts/noto-sans-kr 0.4.4 (400Regular/NotoSansKR_400Regular.ttf). Subset with fontTools pyftsubset
(no layout features, no hinting) to ASCII, Latin-1, general and CJK punctuation, full-width forms and the 2,350 KS X 1001
Hangul syllables plus compatibility jamo (about 0.45 MB); rare syllables and Hanja are not included. Used by PDFs whose
text has Hangul, or Han-only text in a translation whose language is Korean.

NotoSansTC-Regular.ttf: Noto Sans TC 400 (SIL Open Font License 1.1, copyright Google / Adobe), from the npm package
@expo-google-fonts/noto-sans-tc 0.4.4 (400Regular/NotoSansTC_400Regular.ttf). Subset the same way to ASCII, Latin-1,
punctuation, full-width forms and the 5,401 Big5 level 1 (common Traditional) characters (about 1.9 MB). Used for
Han-only text in a translation whose language is Traditional Chinese (Taiwan, Hong Kong).

The text alone cannot tell Chinese, Japanese and Korean ideographs apart: kana selects Japanese and Hangul Korean,
otherwise the translation's language is passed to PdfFont::forLanguage(); with no language the GB2312 font is used.
