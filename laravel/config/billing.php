<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Diocesan Subscription Trial & Checkout Defaults
    |--------------------------------------------------------------------------
    */

    'trial_days' => (int) env('BILLING_TRIAL_DAYS', 14),

    'allow_promotion_codes' => true,

    /*
    |--------------------------------------------------------------------------
    | Diocesan Subscription Plans (Mapped to Stripe Price IDs)
    |--------------------------------------------------------------------------
    |
    | Set the STRIPE_PRICE_* values in your environment (.env / Secret Manager)
    | to match the recurring Price IDs created in your Stripe Dashboard.
    |
    */

    'plans' => [
        'standard' => [
            'name' => 'Diocesan Standard',
            'tagline' => 'Ideal for small-to-mid-sized dioceses and eparchies',
            'description' => 'Everything needed to manage parishes, schools, clergy, formation, public forms, and the U.S. liturgical calendar.',
            'monthly_price_label' => '$199 / mo',
            'annual_price_label' => '$1,990 / yr',
            'monthly_price_id' => env('STRIPE_PRICE_STANDARD_MONTHLY'),
            'annual_price_id' => env('STRIPE_PRICE_STANDARD_ANNUAL'),
            'features' => [
                'Isolated diocesan tenant & custom diocesan logo',
                'Unlimited parishes, schools, offices & apostolates',
                'Clergy directory, assignments & activity timelines',
                'Formation courses, attendance & certification tracking',
                'Public update forms with Review Queue & CSV exports',
                'AI off by default — strict local data stewardship',
            ],
        ],

        'enterprise' => [
            'name' => 'Archdiocesan / Enterprise',
            'tagline' => 'For archdioceses and multi-office pastoral operations',
            'description' => 'Full platform capacity with priority onboarding support, assisted data migration, and custom governance review.',
            'monthly_price_label' => '$499 / mo',
            'annual_price_label' => '$4,990 / yr',
            'monthly_price_id' => env('STRIPE_PRICE_ENTERPRISE_MONTHLY'),
            'annual_price_id' => env('STRIPE_PRICE_ENTERPRISE_ANNUAL'),
            'features' => [
                'Everything in Diocesan Standard',
                'Priority onboarding & assisted Excel/CSV migration',
                'Custom DPA & diocesan legal counsel review support',
                'Dedicated launch check-in & staff training session',
                'Optional paid no-training AI configuration support',
                'Priority email support for diocesan administrators',
            ],
        ],
    ],

];
