<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Active Storefront Theme
    |--------------------------------------------------------------------------
    |
    | The one switch for seasonal looks. 'default' is the original HillNest
    | design: no theme stylesheet, script or extra markup is loaded at all.
    | Set SITE_THEME in .env (or change the fallback below), then run
    | `php artisan config:clear` if the config is cached.
    |
    | A key that isn't listed under 'themes' falls back to 'default'.
    |
    */

    'active' => env('SITE_THEME', 'newyear'),

    /*
    |--------------------------------------------------------------------------
    | Themes
    |--------------------------------------------------------------------------
    |
    | Each theme layers on top of public/css/style.css; it never replaces it.
    |
    |  stylesheet   Loaded after style.css. Scope every rule to
    |               html[data-theme="<key>"] so nothing leaks into other themes.
    |  script       Optional decorations (snow, sparkles…), loaded with defer.
    |               Skipped on checkout pages so payment stays distraction-free.
    |  hide_home_hero  true to leave out the homepage hero while the offer
    |               banner is showing; its headline then becomes the page <h1>.
    |               The hero returns by itself once the promo coupon ends.
    |  promo        Optional homepage offer banner and announcement ticker.
    |               The banner and the coupon line only show while
    |               coupon_code is an all-customer coupon that is still valid
    |               (Admin → Coupons), so an expired or deleted coupon is never
    |               advertised. The discount itself is always worked out on
    |               the server by the coupon system, never from this config.
    |
    | Optional Blade partials in resources/views/themes/<key>/ are picked up
    | automatically: promo-art.blade.php (artwork inside the offer banner).
    |
    | To add a theme (Diwali, Holi…): add an entry here, a stylesheet in
    | public/css/themes/, and optionally a script and partials.
    |
    */

    'themes' => [

        'default' => [
            'label' => 'HillNest Original',
        ],

        'newyear' => [
            'label' => 'New Year',
            'stylesheet' => 'css/themes/newyear.css',
            'script' => 'js/themes/newyear.js',
            'hide_home_hero' => true,
            'promo' => [
                'coupon_code' => env('THEME_PROMO_COUPON', 'NEWYEAR2027'),
                'eyebrow' => 'The HillNest New Year Offer',
                'headline' => 'Begin 2027 with Pure A2 Bilona Ghee',
                'text' => 'A golden start, straight from the Himalayas. Pure A2 bilona ghee, hand-churned in Upper Shimla, for healthier plates and happier tables all year long.',
                'cta_label' => 'Shop the New Year Offer',
                'ticker' => [
                    '🎆 Happy New Year 2027 from the hills of Upper Shimla',
                    '{coupon}',
                    '{shipping}',
                    '✨ Start the year with pure, small-batch A2 bilona ghee',
                    '🎁 Gift a jar of Himalayan goodness this New Year',
                ],
                'ticker_coupon' => '🎉 Extra {value} off with code {code}',
            ],
        ],

        'christmas' => [
            'label' => 'Christmas',
            'stylesheet' => 'css/themes/christmas.css',
            'script' => 'js/themes/christmas.js',
            // Leave the regular homepage hero out while the offer banner shows; the banner takes its place.
            'hide_home_hero' => true,
            'promo' => [
                'coupon_code' => env('THEME_PROMO_COUPON', 'XMAS2026'),
                'eyebrow' => 'The HillNest Christmas Offer',
                'headline' => 'Special Christmas Savings on Pure A2 Bilona Ghee',
                'text' => 'Wrap up the warmth of the Himalayas. Pure A2 bilona ghee, hand-churned in Upper Shimla, for your Christmas table and the people you love.',
                'cta_label' => 'Shop Christmas Gifts',
                'ticker' => [
                    '🎄 Merry Christmas from the hills of Upper Shimla',
                    '{coupon}',
                    '{shipping}',
                    '🎁 Gift pure Himalayan ghee to your loved ones this Christmas',
                    '❄️ Small-batch A2 bilona ghee, slow-cooked over wood fire',
                ],
                // '{coupon}' becomes this line while the coupon is valid, and is dropped otherwise.
                'ticker_coupon' => '🎅 Extra {value} off with code {code}',
            ],
        ],

    ],

];
