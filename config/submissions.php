<?php

return [
    // Private disk (storage/app/submissions, never under public/). Rows made before it existed keep their own `disk` value.
    'disk' => 'submissions',

    // Limits per upload. A phone photo is 3-8 MB; the total caps the whole set of photos.
    'max_file_kb' => (int) env('SUBMISSIONS_MAX_FILE_KB', 10240),
    'max_total_kb' => (int) env('SUBMISSIONS_MAX_TOTAL_KB', 40960),

    // Photos per sheet and PDF pages. Defaults to what answer reading can read in one go, so nothing stored is unreadable.
    'max_pages' => (int) env('SUBMISSIONS_MAX_PAGES', env('AI_ANSWER_READING_MAX_PAGES', 8)),

    // Photos are decoded in memory: refuse huge dimensions before decoding, then shrink to this longest edge.
    'max_pixels' => (int) env('SUBMISSIONS_MAX_PIXELS', 50_000_000),
    'max_edge' => (int) env('SUBMISSIONS_MAX_EDGE', 2600),
    'jpeg_quality' => 85,
];
