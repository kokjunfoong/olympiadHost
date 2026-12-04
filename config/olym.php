<?php

return [
    // Show a "site is busy" strip while CPU use since the last 15 s sample is at or above this
    // percent (0 turns the strip off).
    'busy_cpu' => (float) env('OLYM_BUSY_CPU', 0),

    // Bump it to show the first-login tour again to everyone, e.g. after new features.
    'tour_version' => (int) env('OLYM_TOUR_VERSION', 1),

    // Language the questions are written in. Read once into the database; a later change of this env var does not move it.
    'source_language' => env('OLYM_SOURCE_LANGUAGE', 'English'),

    // Where a login lands: "showcase" (feature cards with live examples) or "dashboard".
    'landing' => env('OLYM_LANDING', 'showcase') === 'dashboard' ? 'dashboard' : 'showcase',

    // What a guest sees at /: "overview" (pitch and buttons) or "login" (redirect to the login page).
    // A signed-in user is sent to the landing above in either mode.
    'home' => env('OLYM_HOME', 'overview') === 'login' ? 'login' : 'overview',

    // POST /guest signs in as demo_readonly_email with no password and no remember-me.
    // Off unless turned on, and refused unless that account exists, is read-only and is not expired.
    'guest_login' => (bool) env('OLYM_GUEST_LOGIN', false),

    // Self sign-up at /register. Off by default: accounts come from the host or olym:provision.
    'registration_open' => (bool) env('OLYM_REGISTRATION_OPEN', false),

    // UI languages offered in the picker (code => name in its own language). Files live in lang/<code>.
    'locales' => [
        'en' => 'English',
        'zh_CN' => '简体中文',
        'ms' => 'Bahasa Melayu',
        'es' => 'Español',
        'fr' => 'Français',
    ],

    'demo' => [
        // Delegation leaders may write their own sections and questions, seen only by their
        // delegation and the host. Off by default; set it true for the demo site.
        'leader_authoring' => (bool) env('OLYM_LEADER_AUTHORING', false),

        // Prefix on titles olym:demo creates. Empty leaves them unchanged.
        // A space is added after it, so titles read "[Sample] Optics".
        'sample_label' => env('OLYM_DEMO_SAMPLE_LABEL', '[Sample]'),
    ],

    // Shown on the login page; the note is hidden while this is empty.
    'request_email' => env('OLYM_REQUEST_EMAIL'),
    'demo_readonly_email' => env('OLYM_DEMO_READONLY_EMAIL'),

    // Content-Security-Policy and the other security headers of web pages (App\Http\Middleware\SecurityHeaders).
    // report_only sends the policy as Content-Security-Policy-Report-Only, to try a change without breaking pages.
    'csp' => [
        'enabled' => (bool) env('OLYM_CSP_ENABLED', true),
        'report_only' => (bool) env('OLYM_CSP_REPORT_ONLY', false),
    ],

    'live' => [
        // Reverb/Pusher/Ably/Redis push live updates; null and log do not, so pages poll instead.
        'enabled' => ! in_array(env('BROADCAST_CONNECTION', env('BROADCAST_DRIVER', 'null')), ['null', 'log'], true),
        'poll_seconds' => max(2, (int) env('OLYM_LIVE_POLL_SECONDS', 10)),
        // The browser connects to the page's own host unless these say otherwise (e.g. behind a proxy).
        'key' => env('REVERB_APP_KEY'),
        'host' => env('OLYM_LIVE_HOST'),
        'port' => env('OLYM_LIVE_PORT', env('REVERB_PORT')),
        'scheme' => env('OLYM_LIVE_SCHEME', env('REVERB_SCHEME')),
    ],

    // "Generate team accounts" on the login page: a guest gets a new test delegation of the chosen
    // country with a leader, a grader, a translator and a reviewer (AI on with the daily caps of config/ai.php), shown once,
    // deleted after ttl_days. Off unless turned on. Its daily_cap counts generated teams only, apart from the provision cap.
    'team_generator' => [
        'enabled' => (bool) env('OLYM_TEAM_GENERATOR', false),
        'per_ip_per_day' => (int) env('OLYM_TEAM_GENERATOR_PER_IP', 1),
        'daily_cap' => (int) env('OLYM_TEAM_GENERATOR_DAILY_CAP', 20),
        'ttl_days' => (int) env('OLYM_TEAM_GENERATOR_TTL_DAYS', 14),
    ],

    'provision' => [
        'account_domain' => env('OLYM_TEST_ACCOUNT_DOMAIN', 'demo.test'),
        'ttl_days' => (int) env('OLYM_PROVISION_TTL_DAYS', 14),
        'first_number' => 10,
        'requester_limit' => (int) env('OLYM_PROVISION_REQUESTER_LIMIT', 1),
        'requester_window_days' => (int) env('OLYM_PROVISION_REQUESTER_WINDOW_DAYS', 7),
        'daily_cap' => (int) env('OLYM_PROVISION_DAILY_CAP', 20),

        // Owner opt-in for permissions that are refused by default
        // (set-questions, manage-exam, manage-users), e.g. ['manage-exam'].
        'allow' => array_filter(explode(',', (string) env('OLYM_PROVISION_ALLOW', ''))),

        // Full ISO 3166-1 alpha-3. Student profiles use this; the generator uses countries below.
        'iso_countries' => explode(' ', 'ABW AFG AGO AIA ALA ALB AND ARE ARG ARM ASM ATA ATF ATG AUS AUT AZE BDI BEL BEN BES BFA BGD BGR BHR BHS BIH BLM BLR BLZ BMU BOL BRA BRB BRN BTN BVT BWA CAF CAN CCK CHE CHL CHN CIV CMR COD COG COK COL COM CPV CRI CUB CUW CXR CYM CYP CZE DEU DJI DMA DNK DOM DZA ECU EGY ERI ESH ESP EST ETH FIN FJI FLK FRA FRO FSM GAB GBR GEO GGY GHA GIB GIN GLP GMB GNB GNQ GRC GRD GRL GTM GUF GUM GUY HKG HMD HND HRV HTI HUN IDN IMN IND IOT IRL IRN IRQ ISL ISR ITA JAM JEY JOR JPN KAZ KEN KGZ KHM KIR KNA KOR KWT LAO LBN LBR LBY LCA LIE LKA LSO LTU LUX LVA MAC MAF MAR MCO MDA MDG MDV MEX MHL MKD MLI MLT MMR MNE MNG MNP MOZ MRT MSR MTQ MUS MWI MYS MYT NAM NCL NER NFK NGA NIC NIU NLD NOR NPL NRU NZL OMN PAK PAN PCN PER PHL PLW PNG POL PRI PRK PRT PRY PSE PYF QAT REU ROU RUS RWA SAU SDN SEN SGP SGS SHN SJM SLB SLE SLV SMR SOM SPM SRB SSD STP SUR SVK SVN SWE SWZ SXM SYC SYR TCA TCD TGO THA TJK TKL TKM TLS TON TTO TUN TUR TUV TWN TZA UGA UKR UMI URY USA UZB VAT VCT VEN VGB VIR VNM VUT WLF WSM YEM ZAF ZMB ZWE'),

        // Code => English name of the one main language the PDFs can print.
        // English-speaking countries stay here so a non-English source language can still offer them.
        // ProvisionLanguages drops a country whose language equals the source language.
        'countries' => [
            'FRA' => 'French',
            'ESP' => 'Spanish',
            'MEX' => 'Spanish',
            'ARG' => 'Spanish',
            'COL' => 'Spanish',
            'CHL' => 'Spanish',
            'PER' => 'Spanish',
            'BOL' => 'Spanish',
            'ECU' => 'Spanish',
            'VEN' => 'Spanish',
            'URY' => 'Spanish',
            'PRY' => 'Spanish',
            'CRI' => 'Spanish',
            'PAN' => 'Spanish',
            'GTM' => 'Spanish',
            'HND' => 'Spanish',
            'SLV' => 'Spanish',
            'NIC' => 'Spanish',
            'CUB' => 'Spanish',
            'DOM' => 'Spanish',
            'PRT' => 'Portuguese',
            'BRA' => 'Portuguese',
            'DEU' => 'German',
            'AUT' => 'German',
            'LIE' => 'German',
            'ITA' => 'Italian',
            'SMR' => 'Italian',
            'MCO' => 'French',
            'AND' => 'Catalan',
            'NLD' => 'Dutch',
            'POL' => 'Polish',
            'CZE' => 'Czech',
            'SVK' => 'Slovak',
            'HUN' => 'Hungarian',
            'ROU' => 'Romanian',
            'MDA' => 'Romanian',
            'HRV' => 'Croatian',
            'SVN' => 'Slovenian',
            'SRB' => 'Serbian',
            'SWE' => 'Swedish',
            'NOR' => 'Norwegian',
            'DNK' => 'Danish',
            'FIN' => 'Finnish',
            'EST' => 'Estonian',
            'LVA' => 'Latvian',
            'LTU' => 'Lithuanian',
            'TUR' => 'Turkish',
            'TKM' => 'Turkmen',
            'IDN' => 'Indonesian',
            'MYS' => 'Malay',
            'BRN' => 'Malay',
            'VNM' => 'Vietnamese',
            'PHL' => 'Filipino',
            'AZE' => 'Azerbaijani',
            'UZB' => 'Uzbek',
            'ALB' => 'Albanian',
            'ISL' => 'Icelandic',
            'RUS' => 'Russian',
            'UKR' => 'Ukrainian',
            'BGR' => 'Bulgarian',
            'BLR' => 'Belarusian',
            'KAZ' => 'Kazakh',
            'MKD' => 'Macedonian',
            'MNG' => 'Mongolian',
            'KGZ' => 'Kyrgyz',
            'GRC' => 'Greek',
            'CYP' => 'Greek',
            'GEO' => 'Georgian',
            'ARM' => 'Armenian',
            'CHN' => 'Chinese',
            'JPN' => 'Japanese',
            'USA' => 'English',
            'GBR' => 'English',
            'AUS' => 'English',
            'NZL' => 'English',
            'IRL' => 'English',
            'CAN' => 'English',
        ],
    ],
];
