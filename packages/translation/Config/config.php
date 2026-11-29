<?php

declare(strict_types=1);

return [
    'default_locale' => 'fr-FR',
    'fallback_locale' => 'fr-FR',
    'locales' => [
        'fr-FR' => [
            'name' => 'French (France)',
            'native_name' => 'Français (France)',
            'direction' => 'ltr',
            'active' => true,
        ],
        'ar-MA' => [
            'name' => 'Arabic (Morocco)',
            'native_name' => 'العربية (المغرب)',
            'direction' => 'rtl',
            'active' => true,
        ],
    ],
    'source_priorities' => [
        'package' => 200,
    ],
];
