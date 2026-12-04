<?php

/*
 | Per-feature AI settings. These are the defaults; an admin override saved in
 | ai_feature_settings wins. API keys live only in config/prism.php (from .env).
 | A feature with provider "none" or a provider without a key is disabled.
 */
return [
    'providers' => [
        'openai' => 'OpenAI',
        'anthropic' => 'Anthropic',
        'gemini' => 'Google Gemini',
        'ollama' => 'Ollama (local)',
        'groq' => 'Groq',
        'openrouter' => 'OpenRouter',
        'mistral' => 'Mistral',
    ],

    // Where each provider's model list is read (appended to its prism url, set in .env by the host, never from a request).
    'model_list' => [
        'paths' => [
            'openai' => '/models', 'anthropic' => '/models', 'groq' => '/models', 'openrouter' => '/models',
            'mistral' => '/models', 'gemini' => '', 'ollama' => '/api/tags',
        ],
        'timeout' => 8,
        'ttl' => 600,
    ],

    // Local development only: answer every call with canned text instead of calling a provider (ignored outside APP_ENV=local or testing; olym:demo then seeds the models).
    'fake_transport' => (bool) env('AI_FAKE_TRANSPORT', false),
    // Simulated latency of a canned reply so spinners show on video; null = 800 ms, or 0 under tests.
    'fake_delay_ms' => env('AI_FAKE_DELAY_MS') !== null ? (int) env('AI_FAKE_DELAY_MS') : null,

    'timeout' => (int) env('AI_TIMEOUT', 30),
    'retries' => (int) env('AI_RETRIES', 1),
    'retry_sleep_ms' => (int) env('AI_RETRY_SLEEP_MS', 200),

    'features' => [
        'translation' => [
            'label' => 'Draft translation',
            'provider' => env('AI_TRANSLATION_PROVIDER', 'none'),
            'model' => env('AI_TRANSLATION_MODEL', 'gpt-4o-mini'),
            'temperature' => (float) env('AI_TRANSLATION_TEMPERATURE', 0.2),
            'max_tokens' => (int) env('AI_TRANSLATION_MAX_TOKENS', 2000),
            'fallback_provider' => env('AI_TRANSLATION_FALLBACK_PROVIDER', 'none'),
            'fallback_model' => env('AI_TRANSLATION_FALLBACK_MODEL', ''),
        ],
        'critique' => [
            'label' => 'Translation critique',
            'provider' => env('AI_CRITIQUE_PROVIDER', 'none'),
            'model' => env('AI_CRITIQUE_MODEL', 'gpt-4o-mini'),
            'temperature' => (float) env('AI_CRITIQUE_TEMPERATURE', 0.3),
            'max_tokens' => (int) env('AI_CRITIQUE_MAX_TOKENS', 1000),
            'fallback_provider' => env('AI_CRITIQUE_FALLBACK_PROVIDER', 'none'),
            'fallback_model' => env('AI_CRITIQUE_FALLBACK_MODEL', ''),
        ],
        'comment_grouping' => [
            'label' => 'Comment grouping',
            'provider' => env('AI_COMMENT_GROUPING_PROVIDER', 'none'),
            'model' => env('AI_COMMENT_GROUPING_MODEL', 'gpt-4o-mini'),
            'temperature' => (float) env('AI_COMMENT_GROUPING_TEMPERATURE', 0.3),
            'max_tokens' => (int) env('AI_COMMENT_GROUPING_MAX_TOKENS', 2000),
            'fallback_provider' => env('AI_COMMENT_GROUPING_FALLBACK_PROVIDER', 'none'),
            'fallback_model' => env('AI_COMMENT_GROUPING_FALLBACK_MODEL', ''),
        ],
        'help_chat' => [
            'label' => 'Help chat',
            'provider' => env('AI_HELP_CHAT_PROVIDER', 'none'),
            'model' => env('AI_HELP_CHAT_MODEL', 'gpt-4o-mini'),
            'temperature' => (float) env('AI_HELP_CHAT_TEMPERATURE', 0.2),
            'max_tokens' => (int) env('AI_HELP_CHAT_MAX_TOKENS', 800),
            'fallback_provider' => env('AI_HELP_CHAT_FALLBACK_PROVIDER', 'none'),
            'fallback_model' => env('AI_HELP_CHAT_FALLBACK_MODEL', ''),
        ],
        'answer_reading' => [
            'label' => 'Answer sheet reading',
            'vision' => true,
            'provider' => env('AI_ANSWER_READING_PROVIDER', 'none'),
            'model' => env('AI_ANSWER_READING_MODEL', 'gpt-4o'),
            'temperature' => (float) env('AI_ANSWER_READING_TEMPERATURE', 0.0),
            'max_tokens' => (int) env('AI_ANSWER_READING_MAX_TOKENS', 4000),
            'fallback_provider' => env('AI_ANSWER_READING_FALLBACK_PROVIDER', 'none'),
            'fallback_model' => env('AI_ANSWER_READING_FALLBACK_MODEL', ''),
        ],
    ],

    // Limits of reading scanned answer sheets. PDFs are rendered to PNG with poppler's pdftoppm/pdfinfo.
    'answer_reading' => [
        'max_bytes' => (int) env('AI_ANSWER_READING_MAX_BYTES', 10 * 1024 * 1024),
        'max_pages' => (int) env('AI_ANSWER_READING_MAX_PAGES', 8),
        // Pixels of a rendered page's long side (pdftoppm -scale-to), whatever the page's size.
        'render_px' => (int) env('AI_ANSWER_READING_RENDER_PX', 2000),
        // Points (1/72 inch) a page may measure on either side; A3 is 842 x 1191, so 1300 leaves some tolerance.
        'max_page_points' => (float) env('AI_ANSWER_READING_MAX_PAGE_POINTS', 1300),
        // Address-space cap of each pdfinfo/pdftoppm run, applied with prlimit (util-linux) when that is
        // installed at the path below, else with a bash `ulimit -v` wrapper; 0 turns the cap off.
        'poppler_memory_bytes' => (int) env('AI_POPPLER_MEMORY_BYTES', 512 * 1024 * 1024),
        'prlimit' => env('AI_PRLIMIT', '/usr/bin/prlimit'),
        // Seconds per poppler run. A read runs pdfinfo then pdftoppm (2x this) before the AI call
        // (ai.timeout, retried); the read-sheet route raises PHP's max_execution_time above that sum.
        'poppler_timeout' => (int) env('AI_POPPLER_TIMEOUT', 20),
        'per_minute' => (int) env('AI_ANSWER_READING_PER_MINUTE', 5),
        // Readings per user per day on the server's keys; 0 is off.
        'daily_per_user' => (int) env('AI_ANSWER_READING_DAILY_PER_USER', 10),
        // USD all readings may cost per day; 0 turns the cap off.
        'daily_cost_cap' => (float) env('AI_ANSWER_READING_DAILY_COST_CAP', 10.00),
        'max_reply_chars' => (int) env('AI_ANSWER_READING_MAX_REPLY_CHARS', 100000),
        'pdftoppm' => env('AI_PDFTOPPM', 'pdftoppm'),
        'pdfinfo' => env('AI_PDFINFO', 'pdfinfo'),
    ],

    // Limits of the "how do I use this site" chat. Every limit is checked before any provider call.
    'help_chat' => [
        'max_chars' => (int) env('AI_HELP_CHAT_MAX_CHARS', 1000),
        'per_minute' => (int) env('AI_HELP_CHAT_PER_MINUTE', 10),
        // Questions per user per day on the server's keys; 0 is off.
        'daily_calls_per_user' => (int) env('AI_HELP_CHAT_DAILY_CALLS', 30),
        'history_turns' => (int) env('AI_HELP_CHAT_HISTORY_TURNS', 6),
        // Input plus output tokens one user may spend on the chat per day. Each question
        // resends the ~5k-token grounding prompt, so this is roughly 25 questions.
        'daily_tokens_per_user' => (int) env('AI_HELP_CHAT_DAILY_TOKENS', 150000),
        // USD the chat may cost per day across all users; 0 turns the cap off.
        'daily_cost_cap' => (float) env('AI_HELP_CHAT_DAILY_COST_CAP', 2.00),
    ],

    // Caps of the single-call features (App\Ai\Limits\FeatureLimits), checked before every provider call:
    // requests per user per day (on the server's keys; free models count too), calls per user per minute,
    // USD per user per day, USD for everyone per day; a cap of 0 is off. Translation calls include model comparisons.
    'limits' => [
        'translation' => [
            'daily_calls_per_user' => (int) env('AI_TRANSLATION_DAILY_CALLS', 30),
            'per_minute' => (int) env('AI_TRANSLATION_PER_MINUTE', 5),
            'daily_cost_per_user' => (float) env('AI_TRANSLATION_DAILY_COST_PER_USER', 0.50),
            'daily_cost_cap' => (float) env('AI_TRANSLATION_DAILY_COST_CAP', 5.00),
        ],
        'critique' => [
            'daily_calls_per_user' => (int) env('AI_CRITIQUE_DAILY_CALLS', 30),
            'per_minute' => (int) env('AI_CRITIQUE_PER_MINUTE', 5),
            'daily_cost_per_user' => (float) env('AI_CRITIQUE_DAILY_COST_PER_USER', 0.25),
            'daily_cost_cap' => (float) env('AI_CRITIQUE_DAILY_COST_CAP', 2.50),
        ],
        'comment_grouping' => [
            'daily_calls_per_user' => (int) env('AI_COMMENT_GROUPING_DAILY_CALLS', 10),
            'per_minute' => (int) env('AI_COMMENT_GROUPING_PER_MINUTE', 3),
            'daily_cost_per_user' => (float) env('AI_COMMENT_GROUPING_DAILY_COST_PER_USER', 0.50),
            'daily_cost_cap' => (float) env('AI_COMMENT_GROUPING_DAILY_COST_CAP', 2.00),
        ],
    ],

    // Users' own provider keys (profile page). A call on a user's key skips the daily call and cost caps
    // above; one call per feature at a time and this per-minute limit still apply. Only providers with a
    // fixed public API: a user never gives a URL, and ollama (a host-set local URL) is never allowed.
    'user_keys' => [
        'enabled' => (bool) env('AI_USER_KEYS', true),
        'providers' => array_values(array_filter(array_map('trim', explode(',', (string) env('AI_USER_KEY_PROVIDERS', 'openai,anthropic,gemini,groq,openrouter,mistral'))))),
        'per_minute' => (int) env('AI_USER_KEY_PER_MINUTE', 20),
    ],

    // Calls of one capped feature that may run at once for everyone; the global daily cost cap can be
    // overshot by at most this many calls. Each user also runs one call per feature at a time.
    'concurrent_calls' => (int) env('AI_CONCURRENT_CALLS', 3),

    // USD per million tokens the cost caps count for a model with no price (below or host-entered),
    // so a local or unlisted model still uses up the caps. The usage log keeps its cost empty.
    'fallback_price' => [
        'input' => (float) env('AI_FALLBACK_PRICE_INPUT', 3.00),
        'output' => (float) env('AI_FALLBACK_PRICE_OUTPUT', 15.00),
    ],

    // Comparing models on one draft costs one call per model, so it has its own caps on top of the translation feature.
    'compare' => [
        'max_models' => (int) env('AI_COMPARE_MAX_MODELS', 3),
        'per_minute' => (int) env('AI_COMPARE_PER_MINUTE', 2),
        'daily_runs_per_user' => (int) env('AI_COMPARE_DAILY_RUNS', 5),
        // USD of translation-feature calls (compare included) one user may cost per day, and everyone together; 0 turns a cap off.
        'daily_cost_per_user' => (float) env('AI_COMPARE_DAILY_COST_PER_USER', 0.50),
        'daily_cost_cap' => (float) env('AI_COMPARE_DAILY_COST_CAP', 5.00),
        'max_reply_chars' => (int) env('AI_COMPARE_MAX_REPLY_CHARS', 20000),
    ],

    // Models each adapter offers; the host approves a subset per feature on /admin/ai/adapters.
    // Prices below are matched by id; the host can add models that are not listed here.
    'models' => [
        'openai' => [
            'gpt-4o-mini' => ['name' => 'GPT-4o mini', 'note' => 'Fast and cheap; 128k context', 'vision' => true],
            'gpt-4o' => ['name' => 'GPT-4o', 'note' => 'Stronger general model; 128k context', 'vision' => true],
        ],
        'anthropic' => [
            'claude-haiku-4-5' => ['name' => 'Claude Haiku 4.5', 'note' => 'Fast and cheap; 200k context', 'vision' => true],
            'claude-sonnet-4-5' => ['name' => 'Claude Sonnet 4.5', 'note' => 'Balanced quality and cost; 200k context', 'vision' => true],
        ],
        'gemini' => [
            'gemini-3.5-flash' => ['name' => 'Gemini 3.5 Flash', 'note' => 'Fast; free tier for new keys (2.5 Flash closed to new users)', 'vision' => true],
            'gemini-2.5-flash' => ['name' => 'Gemini 2.5 Flash', 'note' => 'Fast; 1M context', 'vision' => true],
            'gemini-2.5-pro' => ['name' => 'Gemini 2.5 Pro', 'note' => 'Strongest Gemini; 1M context', 'vision' => true],
        ],
        'ollama' => [],
        'groq' => [
            'openai/gpt-oss-120b' => ['name' => 'GPT-OSS 120B', 'note' => 'free tier, rate limited', 'vision' => false],
            'qwen/qwen3.8-27b' => ['name' => 'Qwen 3.8 27B', 'note' => 'free tier, rate limited', 'vision' => false],
        ],
        'openrouter' => [
            'google/gemma-4-31b-it:free' => ['name' => 'Gemma 4 31B', 'note' => 'free tier, rate limited', 'vision' => true],
        ],
        'mistral' => [
            'mistral-small-latest' => ['name' => 'Mistral Small', 'note' => 'free tier, rate limited', 'vision' => true],
        ],
    ],

    // USD per million tokens: [input, output]. Unlisted models log no cost.
    'prices' => [
        'openai' => [
            'gpt-4o-mini' => [0.15, 0.60],
            'gpt-4o' => [2.50, 10.00],
        ],
        'anthropic' => [
            'claude-haiku-4-5' => [1.00, 5.00],
            'claude-sonnet-4-5' => [3.00, 15.00],
        ],
        'gemini' => [
            'gemini-2.5-flash' => [0.30, 2.50],
            'gemini-2.5-pro' => [1.25, 10.00],
        ],
        'ollama' => [],
        'groq' => [
            'openai/gpt-oss-120b' => [0, 0],
            'qwen/qwen3.8-27b' => [0, 0],
        ],
        'openrouter' => [
            'google/gemma-4-31b-it:free' => [0, 0],
        ],
        'mistral' => [
            'mistral-small-latest' => [0, 0],
        ],
    ],
];
