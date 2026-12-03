<?php

use App\Models\User;
use Core\Http\Request;
use Core\Http\Response;
use Core\Middleware\AuthMiddleware;
use Core\Middleware\CsrfMiddleware;
use Core\Routing\Router;
use NM\Services\Newsletter\Controllers\NewsletterController;
use NM\Services\Newsletter\Services\NewsletterConfigurationStore;
use NM\Services\Newsletter\Services\NewsletterIntegrationManager;
use NM\Services\Newsletter\Services\NewsletterState;
use NM\Services\Newsletter\Services\SubscriptionService;
use Core\Services\IndependentServiceRegistry;
use Core\Filesystem\FileInterface;
use Core\Support\Asset\AssetManager;

$resolveController = static fn(): NewsletterController => new NewsletterController(
    app()->get(NewsletterState::class),
    app()->get(SubscriptionService::class),
    app()->get(NewsletterConfigurationStore::class),
    app()->get(NewsletterIntegrationManager::class),
    app()->get(IndependentServiceRegistry::class),
);

$router->get('/newsletter/confirm', fn(Request $request): Response =>
    $resolveController()->publicPage($request)
);
$router->get('/newsletter/unsubscribe', fn(Request $request): Response =>
    $resolveController()->publicPage($request)
);

$router->middleware([CsrfMiddleware::class, 'throttle:newsletter-subscribe:10,60'])
    ->post('/api/newsletter/subscribe', fn(Request $request): Response =>
        $resolveController()->subscribe($request)
    );
$router->middleware([CsrfMiddleware::class, 'throttle:newsletter-confirm:20,60'])
    ->post('/api/newsletter/confirm', fn(Request $request): Response =>
        $resolveController()->confirm($request)
    );
$router->middleware([CsrfMiddleware::class, 'throttle:newsletter-unsubscribe:20,60'])
    ->post('/api/newsletter/unsubscribe', fn(Request $request): Response =>
        $resolveController()->unsubscribe($request)
    );

$router->prefix('dashboard/newsletter')
    ->middleware(['throttle:500', AuthMiddleware::class, 'access:' . User::MODERATOR_LEVEL])
    ->group(function (Router $router) use ($resolveController): void {
        $router->get('', fn(Request $request): Response => $resolveController()->dashboard($request));
        $router->get('/data', fn(Request $request): Response => $resolveController()->data($request));
        $router->get('/configuration', fn(): Response => $resolveController()->configurationData());
        $router->middleware(CsrfMiddleware::class)->post('/configuration', fn(Request $request): Response =>
            $resolveController()->configuration($request)
        );
        $router->middleware(CsrfMiddleware::class)->post('/subscribers/{id}/deactivate', fn(Request $request, string $id): Response =>
            $resolveController()->deactivateSubscriber($request, $id)
        );
        $router->middleware(CsrfMiddleware::class)->post('/sends', fn(Request $request): Response =>
            $resolveController()->createSend($request)
        );
    });

$router->get('/dashboard/service-assets/newsletter/{filename}', static function (
    Request $request,
    string $filename
): Response {
    $definition = app()->get(IndependentServiceRegistry::class)->get('newsletter');
    $resources = $definition?->componentPath('resources');
    if ($resources === null) {
        throw new \Core\Exceptions\Http\NotFoundHttpException();
    }
    app()->get(FileInterface::class)->setPath(
        'newsletter-service-assets',
        $resources . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'scripts'
    );
    return app()->get(AssetManager::class)->respond($request, 'newsletter-service-assets', $filename);
});
