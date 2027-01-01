<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Official Source Domain Allowlist
    |--------------------------------------------------------------------------
    |
    | Automated checks may ONLY fetch HTTPS URLs hosted on official Holy See
    | (`.va` / `vatican.va`) or U.S. Apostolic Nunciature (`nuntiususa.org`)
    | domains. Every other host is rejected fail-closed.
    |
    */

    'allowed_host_suffixes' => [
        '.va',
        'vatican.va',
        'nuntiususa.org',
    ],

    'sources' => [
        'pope_url' => env('HOLY_SEE_POPE_URL', 'https://www.vatican.va/content/vatican/en.html'),
        'nuncio_url' => env('HOLY_SEE_NUNCIO_URL', 'https://www.nuntiususa.org'),
        'curia_index_url' => env('HOLY_SEE_CURIA_URL', 'https://www.vatican.va/content/romancuria/en.html'),
        'cardinals_general_url' => env(
            'HOLY_SEE_CARDINALS_URL',
            'https://press.vatican.va/content/salastampa/en/documentation/cardinali_statistics/elencogenerale.html'
        ),
    ],

    'http_timeout' => (int) env('HOLY_SEE_HTTP_TIMEOUT', 20),

    'user_agent' => 'DRM-Catholic-Catalog-Sync/1.0 (+https://drm.catholic.work)',

    /*
    |--------------------------------------------------------------------------
    | Fail-Closed Safety Guardrails
    |--------------------------------------------------------------------------
    */

    'safety' => [
        'min_institutions' => 25,
        'max_institution_drop_percent' => 10,
        'min_cardinals' => 10,
        'max_cardinal_drop_percent' => 20,
    ],

];
