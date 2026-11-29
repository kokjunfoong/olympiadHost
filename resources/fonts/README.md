DroidSansFallbackSubset.ttf: DroidSansFallbackFull.ttf (Android Open Source Project, Apache License 2.0)
reduced to ASCII, CJK punctuation, full-width forms and the 7,000 GB2312 characters (about 1 MB) so
dompdf can print Simplified Chinese. Used for PDFs whose text has Chinese characters (and no kana); see app/Support/PdfFont.php.

NotoSansJP-Regular.ttf: Noto Sans JP 400 static TrueType (5.7 MB, full Japanese coverage; no Hangul), SIL Open
Font License 1.1, copyright Adobe (Source Han Sans / Noto Sans CJK). Taken from the npm package
@expo-google-fonts/noto-sans-jp 0.4.4 (400Regular/NotoSansJP_400Regular.ttf). Used by PDFs whose text contains
kana; one file serves normal and bold. The PDF font is chosen from the printed text, see app/Support/PdfFont.php;
dompdf font subsetting is on (config/dompdf.php) so a PDF embeds only the glyphs it uses.
