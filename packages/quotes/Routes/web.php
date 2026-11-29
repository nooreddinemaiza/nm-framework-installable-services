<?php

use App\Models\User;
use Core\Filesystem\FileInterface;
use Core\Http\Request;
use Core\Http\Response;
use Core\Database\ConnectionManager;
use Core\Middleware\AuthMiddleware;
use Core\Middleware\CsrfMiddleware;
use Core\Middleware\ThrottleMiddleware;
use Core\Routing\Router;
use Core\Security\RateLimiter;
use Core\Services\IndependentServiceRegistry;
use Core\Support\Asset\AssetManager;
use Core\Services\Registry\IndependentServiceManager;
use NM\Services\Quotes\Controllers\QuoteConfigurationController;
use NM\Services\Quotes\Controllers\QuoteController;
use NM\Services\Quotes\Controllers\QuoteCatalogController;
use NM\Services\Quotes\Controllers\QuotePublicController;
use NM\Services\Quotes\Quotes\QuoteAttachmentService;
use NM\Services\Quotes\Quotes\QuoteCatalogService;
use NM\Services\Quotes\Quotes\QuoteConfigurationStore;
use NM\Services\Quotes\Quotes\QuoteCustomerAccess;
use NM\Services\Quotes\Quotes\QuotePdfService;
use NM\Services\Quotes\Quotes\QuoteRepository;
use NM\Services\Quotes\Quotes\QuoteResponseService;
use NM\Services\Quotes\Quotes\QuoteService;
use NM\Services\Quotes\Quotes\QuoteServiceState;

$resolveController = static fn(bool $withView = false): QuoteController => new QuoteController(
    app()->session(),
    app()->get(QuoteService::class),
    app()->get(QuoteRepository::class),
    app()->get(QuotePdfService::class),
    app()->get(QuoteServiceState::class),
    app()->get(QuoteConfigurationStore::class),
    app()->get(QuoteCatalogService::class),
    app()->get(QuoteResponseService::class),
    app()->get(QuoteAttachmentService::class),
    app()->get(QuoteCustomerAccess::class),
    app()->get(ConnectionManager::class)->connection(),
    $withView ? app()->viewFactory() : null
);
$resolveCatalogController = static fn(bool $withView = false): QuoteCatalogController => new QuoteCatalogController(
    app()->session(),
    app()->get(QuoteCatalogService::class),
    app()->get(QuoteServiceState::class),
    $withView ? app()->viewFactory() : null
);
$resolvePublicController = static fn(bool $withView = false): QuotePublicController => new QuotePublicController(
    app()->session(),
    app()->get(QuoteCatalogService::class),
    app()->get(QuoteConfigurationStore::class),
    app()->get(QuoteRepository::class),
    app()->get(QuoteServiceState::class),
    app()->get(QuoteResponseService::class),
    app()->get(QuoteCustomerAccess::class),
    app()->get(ConnectionManager::class)->connection(),
    $withView ? app()->viewFactory() : null
);
$resolveConfigurationController = static fn(): QuoteConfigurationController => new QuoteConfigurationController(
    app()->session(),
    app()->get(QuoteConfigurationStore::class),
    app()->get(IndependentServiceManager::class),
);
$catalogSearchThrottle = new ThrottleMiddleware(
    app()->get(RateLimiter::class),
    maxAttempts: 60,
    scope: 'quotes-catalog-search',
);
$quoteSubmitThrottle = new ThrottleMiddleware(
    app()->get(RateLimiter::class),
    maxAttempts: 10,
    scope: 'quotes-submit',
);

$router->middleware([AuthMiddleware::class, CsrfMiddleware::class])
    ->post('/dashboard/quotes/configuration', fn(Request $request) => $resolveConfigurationController()->save($request));

$router->prefix('dashboard/')
    ->middleware(['throthle:500', AuthMiddleware::class, 'access:' . User::MODERATOR_LEVEL])
    ->group(function (Router $router) use ($resolveController, $resolveCatalogController): void {
        $router->prefix('quotes')
            ->withoutMiddleware('access:' . User::MODERATOR_LEVEL)
            ->group(function (Router $router) use ($resolveController, $resolveCatalogController): void {
                $router->get('', fn(Request $request) => $resolveController(true)->index($request));
                $router->get('/data', fn(Request $request) => $resolveController()->data($request));
                $router->get('/detail', fn(Request $request) => $resolveController()->detail($request));
                $router->post('/update', fn(Request $request) => $resolveController()->update($request))
                    ->middleware(CsrfMiddleware::class);
                $router->post('/email', fn(Request $request) => $resolveController()->email($request))
                    ->middleware(CsrfMiddleware::class);
                $router->post('/status', fn(Request $request) => $resolveController()->updateStatus($request))
                    ->middleware(CsrfMiddleware::class);
                $router->post('/delete', fn(Request $request) => $resolveController()->delete($request))
                    ->middleware(CsrfMiddleware::class);
                $router->get('/pdf', fn(Request $request) => $resolveController()->pdf($request));
                $router->get('/csv', fn(Request $request) => $resolveController()->csv($request));
                $router->get('/catalog', fn(Request $request) => $resolveCatalogController(true)->index());
                $router->get('/catalog/data', fn(Request $request) => $resolveCatalogController()->data($request));
                $router->get('/catalog/item', fn(Request $request) => $resolveCatalogController()->itemDetail($request));
                $router->post('/catalog/items', fn(Request $request) => $resolveCatalogController()->saveItem($request))
                    ->middleware(CsrfMiddleware::class);
                $router->post('/catalog/items/archive', fn(Request $request) => $resolveCatalogController()->archiveItem($request))
                    ->middleware(CsrfMiddleware::class);
                $router->post('/catalog/categories', fn(Request $request) => $resolveCatalogController()->saveCategory($request))
                    ->middleware(CsrfMiddleware::class);
                $router->post('/catalog/categories/archive', fn(Request $request) => $resolveCatalogController()->archiveCategory($request))
                    ->middleware(CsrfMiddleware::class);
                $router->post('/responses/save', fn(Request $request) => $resolveController()->saveResponse($request))
                    ->middleware(CsrfMiddleware::class);
                $router->post('/responses/send', fn(Request $request) => $resolveController()->sendResponse($request))
                    ->middleware(CsrfMiddleware::class);
                $router->get('/response-pdf', fn(Request $request) => $resolveController()->responsePdf($request));
                $router->get('/attachments/{attachmentId}', fn(Request $request, string $attachmentId) => $resolveController()->attachment($request, $attachmentId));
            });
    });

$router->get('/quotes', static fn() => new \Core\Http\RedirectResponse('/quotes/catalog'));
$router->get('/quotes/catalog', fn(Request $request) => $resolvePublicController(true)->catalog($request));
$router->get('/quotes/catalog/{slug}', fn(Request $request, string $slug) => $resolvePublicController(true)->detail($slug));
$router->get('/quotes/cart', fn() => $resolvePublicController(true)->cartPage());
$router->post('/quotes/cart/add', fn(Request $request) => $resolvePublicController()->addCartItemFallback($request))
    ->middleware(CsrfMiddleware::class);
$router->get('/quotes/request', fn() => $resolvePublicController(true)->requestPage());
$router->get('/quotes/request/{reference}/confirmation', fn(Request $request, string $reference) => $resolvePublicController(true)->confirmation($reference));
$router->get('/quotes/verification/{reference}', fn(Request $request, string $reference) => $resolvePublicController(true)->verification($request, $reference));
$router->post('/quotes/verification/{reference}/accept', fn(Request $request, string $reference) => $resolvePublicController()->acceptResponse($request, $reference))
    ->middleware(CsrfMiddleware::class);
$router->get('/api/quotes/catalog-item/{id}', fn(Request $request, string $id) => $resolvePublicController()->itemData($id));
$router->get('/api/quotes/cart', fn() => $resolvePublicController()->cartData());
$router->post('/api/quotes/cart', fn(Request $request) => $resolvePublicController()->addCartItem($request))
    ->middleware(CsrfMiddleware::class);
$router->post('/api/quotes/cart/{lineId}', fn(Request $request, string $lineId) => $resolvePublicController()->updateCartItem($request, $lineId))
    ->middleware(CsrfMiddleware::class);
$router->delete('/api/quotes/cart/{lineId}', fn(Request $request, string $lineId) => $resolvePublicController()->removeCartItem($lineId))
    ->middleware(CsrfMiddleware::class);
$router->get('/api/quotes/catalog-search', fn(Request $request) => $resolveController()->search($request))
    ->middleware($catalogSearchThrottle);
$router->post('/api/quotes/submit', fn(Request $request) => $resolveController()->submit($request))
    ->middleware([$quoteSubmitThrottle, CsrfMiddleware::class]);

$router->get('/dashboard/service-assets/quotes/{filename}', static function (
    Request $request,
    string $filename
): Response {
    $definition = app()->get(IndependentServiceRegistry::class)->get('quotes');
    $resources = $definition?->componentPath('resources');
    if ($resources === null) {
        throw new \Core\Exceptions\Http\NotFoundHttpException();
    }

    app()->get(FileInterface::class)->setPath(
        'quotes-service-assets',
        $resources . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'scripts'
    );

    return app()->get(AssetManager::class)->respond($request, 'quotes-service-assets', $filename);
});
