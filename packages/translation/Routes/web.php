<?php

use NM\Services\Translation\Controllers\TranslationConfigurationController;
use Core\Http\Request;
use NM\Services\Translation\Controllers\LocaleController;

$localeRouteExists = false;
foreach ($router->getRoutes()->get('POST') as $route) {
    if ($route->getUri() === '/locale') {
        $localeRouteExists = true;
        break;
    }
}

if (!$localeRouteExists) {
    $router->post('/locale', [LocaleController::class, 'update']);
}

$router->middleware([
    \Core\Middleware\AuthMiddleware::class,
])->post(
    '/dashboard/settings/services/translation',
    static fn(Request $request): \Core\Http\Response => app()
        ->get(TranslationConfigurationController::class)
        ->save($request),
);
