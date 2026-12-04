<?php

use App\Models\User;
use Core\Http\Request;
use Core\Http\Response;
use Core\Middleware\AuthMiddleware;
use Core\Middleware\CsrfMiddleware;
use Core\Middleware\ThrottleMiddleware;
use Core\Routing\Router;
use Core\Security\RateLimiter;
use NM\Services\Newsletter\Controllers\NewsletterController;
use NM\Services\Newsletter\Services\NewsletterConfigurationStore;
use NM\Services\Newsletter\Services\NewsletterIntegrationManager;
use NM\Services\Newsletter\Services\NewsletterState;
use NM\Services\Newsletter\Services\SubscriptionService;
use Core\Services\IndependentServiceRegistry;
use Core\Filesystem\FileInterface;
use Core\Support\Asset\AssetManager;
use Core\View\ViewFactory;

$resolveController = static fn(): NewsletterController => new NewsletterController(
    app()->get(NewsletterState::class),
    app()->get(SubscriptionService::class),
    app()->get(NewsletterConfigurationStore::class),
    app()->get(NewsletterIntegrationManager::class),
    app()->get(IndependentServiceRegistry::class),
    app()->get(ViewFactory::class),
);
$newsletterThrottle = static fn(string $scope, int $maxAttempts): ThrottleMiddleware =>
    new ThrottleMiddleware(app()->get(RateLimiter::class), $maxAttempts, 60, scope: $scope);

$router->get('/newsletter/confirm', fn(Request $request): Response =>
    $resolveController()->publicPage($request)
);
$router->get('/newsletter/unsubscribe', fn(Request $request): Response =>
    $resolveController()->publicPage($request)
);

$router->middleware([CsrfMiddleware::class, $newsletterThrottle('newsletter-subscribe', 10)])
    ->post('/api/newsletter/subscribe', fn(Request $request): Response =>
        $resolveController()->subscribe($request)
    );
$router->middleware([CsrfMiddleware::class, $newsletterThrottle('newsletter-confirm', 20)])
    ->post('/api/newsletter/confirm', fn(Request $request): Response =>
        $resolveController()->confirm($request)
    );
$router->middleware([CsrfMiddleware::class, $newsletterThrottle('newsletter-unsubscribe', 20)])
    ->post('/api/newsletter/unsubscribe', fn(Request $request): Response =>
        $resolveController()->unsubscribe($request)
    );

$router->prefix('dashboard/newsletter')
    ->middleware(['throttle:500', AuthMiddleware::class, 'access:' . User::MODERATOR_LEVEL])
    ->group(function (Router $router) use ($resolveController): void {
        $router->get('', fn(Request $request): Response => $resolveController()->dashboard($request));
        $router->get('/data', fn(Request $request): Response => $resolveController()->data($request));
        $router->get('/categories', fn(): Response => $resolveController()->categories());
        $router->get('/statistics', fn(Request $request): Response => $resolveController()->statistics($request));
        $router->middleware(CsrfMiddleware::class)->post('/categories', fn(Request $request): Response =>
            $resolveController()->saveCategory($request)
        );
        $router->middleware(CsrfMiddleware::class)->post('/categories/{id}/delete', fn(Request $request, string $id): Response =>
            $resolveController()->deleteCategory($id)
        );
        $router->middleware(CsrfMiddleware::class)->post('/subscribers/bulk', fn(Request $request): Response =>
            $resolveController()->bulkAction($request)
        );
        $router->middleware(CsrfMiddleware::class)->post('/subscribers', fn(Request $request): Response =>
            $resolveController()->createSubscriber($request)
        );
        $router->middleware(CsrfMiddleware::class)->post('/subscribers/send', fn(Request $request): Response =>
            $resolveController()->sendNewsletterMessage($request)
        );
        $router->get('/configuration', fn(): Response => $resolveController()->configurationData());
        $router->middleware(CsrfMiddleware::class)->post('/configuration', fn(Request $request): Response =>
            $resolveController()->configuration($request)
        );
        $router->middleware(CsrfMiddleware::class)->post('/subscribers/{id}/deactivate', fn(Request $request, string $id): Response =>
            $resolveController()->deactivateSubscriber($request, $id)
        );
        $router->middleware(CsrfMiddleware::class)->post('/subscribers/{id}/delete', fn(Request $request, string $id): Response =>
            $resolveController()->deleteSubscriber($id)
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
