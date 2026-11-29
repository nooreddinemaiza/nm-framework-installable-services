<?php

declare(strict_types=1);

namespace NM\Services\Quotes\Controllers;

use App\Helpers\NavbarFactory;
use App\Models\User;
use Core\Exceptions\Http\GateException;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Security\CsrfTokenManager;
use Core\View\ViewFactory;
use InvalidArgumentException;
use NM\Services\Quotes\Models\QuoteCatalogItem;
use NM\Services\Quotes\Models\QuoteCategory;
use NM\Services\Quotes\Quotes\QuoteCatalogService;
use NM\Services\Quotes\Quotes\QuoteServiceState;

final class QuoteCatalogController
{
    public function __construct(
        private readonly SessionInterface $session,
        private readonly QuoteCatalogService $catalog,
        private readonly QuoteServiceState $serviceState,
        private readonly ?ViewFactory $factory = null,
    ) {
    }

    public function index(): Response
    {
        $user = $this->requireCatalogManager();
        $this->assertEnabled();
        if (!$this->factory instanceof ViewFactory) {
            throw new \RuntimeException('La fabrique de vues n’est pas disponible.');
        }

        return new Response($this->factory->renderWithLayout('app', 'dashboard', [
            'title' => 'Catalogue des devis',
            'csrf_token' => (new CsrfTokenManager($this->session, 'token'))->generateToken(),
            'user' => $user->toArray(),
            'navelements' => NavbarFactory::navbar($user, 'quotes-catalog'),
            'admin_permissions' => $user->effectivePermissions('string'),
            'content_name' => 'dashboard.quotes-catalog',
            'activeNavTab' => 'quotes',
            'showHome' => true,
            'breadcrumbs' => [
                ['label' => 'Ventes'],
                ['label' => 'Devis', 'url' => '/dashboard/quotes'],
                ['label' => 'Catalogue'],
            ],
        ]));
    }

    public function data(Request $request): Response
    {
        $this->requireCatalogManager();
        $this->assertEnabled();
        $page = max(1, $request->query->getInt('page', 1));
        $perPage = min(100, max(1, $request->query->getInt('per_page', 30)));
        $type = $request->query->getString('type', 'all');
        $status = $request->query->getString('status', 'all');
        $term = trim($request->query->getString('term'));
        if ($term !== '' && strlen($term) > 190) {
            return $this->json(['success' => false, 'error' => 'Le terme de recherche est trop long.'], 422);
        }

        $query = QuoteCatalogItem::query();
        if ($type !== '' && $type !== 'all') {
            if (!in_array($type, ['product', 'service', 'bundle'], true)) {
                return $this->json(['success' => false, 'error' => 'Le type demandé est invalide.'], 422);
            }
            $query->where('item_type', '=', $type);
        }
        if ($status !== '' && $status !== 'all') {
            if (!in_array($status, ['active', 'draft', 'archived'], true)) {
                return $this->json(['success' => false, 'error' => 'Le statut demandé est invalide.'], 422);
            }
            $query->where('status', '=', $status);
        }
        if ($term !== '') {
            $query->where(function ($builder) use ($term): void {
                $builder->where('name', 'LIKE', '%' . $term . '%')
                    ->orWhere('reference', 'LIKE', '%' . $term . '%');
            });
        }
        $total = $query->count();
        $items = $query->orderBy('item_type')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        return $this->json([
            'success' => true,
            'data' => array_map(static fn(QuoteCatalogItem $item): array => $item->toArray(), $items),
            'categories' => $this->catalog->categories(true),
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'pages' => max(1, (int) ceil($total / $perPage)),
            ],
        ]);
    }

    public function itemDetail(Request $request): Response
    {
        $this->requireCatalogManager();
        $this->assertEnabled();
        $id = $request->query->getInt('id');
        $item = $id > 0 ? QuoteCatalogItem::find($id) : null;
        if ($item === null) {
            throw new NotFoundHttpException();
        }
        return $this->json([
            'success' => true,
            'data' => $item->toArray(),
            'options' => array_map(
                static fn(\NM\Services\Quotes\Models\QuoteItemOption $option): array => $option->toArray(),
                $this->catalog->options($id, false),
            ),
        ]);
    }

    public function saveItem(Request $request): Response
    {
        $this->requireCatalogManager();
        $this->assertEnabled();
        try {
            $data = $this->payload($request);
            $id = $this->optionalId($data['id'] ?? null);
            $options = $data['options'] ?? [];
            if (!is_array($options) || !array_is_list($options)) {
                throw new InvalidArgumentException('La liste des options est invalide.');
            }
            $item = $this->catalog->saveItem($data, $options, $id);
            return $this->json(['success' => true, 'data' => $item->toArray()], $id === null ? 201 : 200);
        } catch (InvalidArgumentException $exception) {
            return $this->json(['success' => false, 'error' => $exception->getMessage()], 422);
        }
    }

    public function saveCategory(Request $request): Response
    {
        $this->requireCatalogManager();
        $this->assertEnabled();
        try {
            $data = $this->payload($request);
            $id = $this->optionalId($data['id'] ?? null);
            $category = $this->catalog->saveCategory($data, $id);
            return $this->json(['success' => true, 'data' => $category->toArray()], $id === null ? 201 : 200);
        } catch (InvalidArgumentException $exception) {
            return $this->json(['success' => false, 'error' => $exception->getMessage()], 422);
        }
    }

    public function archiveItem(Request $request): Response
    {
        $this->requireCatalogManager();
        $this->assertEnabled();
        try {
            $data = $this->payload($request);
            $id = $this->optionalId($data['id'] ?? null);
            if ($id === null) {
                throw new InvalidArgumentException('L’identifiant de l’offre est obligatoire.');
            }
            $item = QuoteCatalogItem::find($id);
            if ($item === null) {
                throw new NotFoundHttpException();
            }
            $item->update(['status' => 'archived']);
            return $this->json(['success' => true, 'data' => $item->toArray()]);
        } catch (InvalidArgumentException $exception) {
            return $this->json(['success' => false, 'error' => $exception->getMessage()], 422);
        }
    }

    public function archiveCategory(Request $request): Response
    {
        $this->requireCatalogManager();
        $this->assertEnabled();
        try {
            $data = $this->payload($request);
            $id = $this->optionalId($data['id'] ?? null);
            if ($id === null) {
                throw new InvalidArgumentException('L’identifiant de la catégorie est obligatoire.');
            }
            $category = QuoteCategory::find($id);
            if ($category === null) {
                throw new NotFoundHttpException();
            }
            $category->update(['status' => 'archived']);
            return $this->json(['success' => true, 'data' => $category->toArray()]);
        } catch (InvalidArgumentException $exception) {
            return $this->json(['success' => false, 'error' => $exception->getMessage()], 422);
        }
    }

    private function requireCatalogManager(): User
    {
        $userId = $this->session->getUserId();
        $user = $userId === null ? null : User::find($userId);
        if (!$user instanceof User || !$user->is_active()
            || (!$user->isSuper() && !$user->hasPermission('quotes.catalog.manage'))) {
            throw new GateException();
        }
        return $user;
    }

    private function assertEnabled(): void
    {
        $this->serviceState->assertEnabled();
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $payload = $request->isJson() ? $request->json() : $request->request->all();
        if (!is_array($payload)) {
            throw new InvalidArgumentException('Le contenu envoyé est invalide.');
        }
        return $payload;
    }

    private function optionalId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            throw new InvalidArgumentException('L’identifiant envoyé est invalide.');
        }
        return $id;
    }

    /** @param array<string, mixed> $data */
    private function json(array $data, int $status = 200): Response
    {
        return new Response(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $status, [
            'Content-Type' => 'application/json; charset=UTF-8',
        ]);
    }
}
