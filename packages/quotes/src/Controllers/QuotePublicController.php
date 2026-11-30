<?php

declare(strict_types=1);

namespace NM\Services\Quotes\Controllers;

use Core\Exceptions\Http\NotFoundHttpException;
use Core\Http\RedirectResponse;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\View\ViewFactory;
use Core\Exceptions\Http\GateException;
use InvalidArgumentException;
use NM\Services\Quotes\Models\QuoteRecord;
use NM\Services\Quotes\Quotes\QuoteCatalogService;
use NM\Services\Quotes\Quotes\QuoteConfigurationStore;
use NM\Services\Quotes\Quotes\QuoteRepository;
use NM\Services\Quotes\Quotes\QuoteResponseService;
use NM\Services\Quotes\Quotes\QuoteServiceState;
use NM\Services\Quotes\Quotes\QuoteCustomerAccess;
use NM\Services\Quotes\Models\QuoteItemRecord;
use Core\Database\Connection;
use NM\Services\Quotes\Quotes\Domain\QuoteState;

final class QuotePublicController extends Controller
{
    public function __construct(
        private readonly SessionInterface $session,
        private readonly QuoteCatalogService $catalog,
        private readonly QuoteConfigurationStore $configuration,
        private readonly QuoteRepository $quotes,
        private readonly QuoteServiceState $serviceState,
        private readonly QuoteResponseService $responses,
        private readonly QuoteCustomerAccess $customerAccess,
        private readonly Connection $connection,
        private readonly ?ViewFactory $factory = null,
    ) {
    }

    public function catalog(Request $request): Response
    {
        $this->assertPublic();
        $filters = [
            'term' => $request->query->getString('q'),
            'type' => $request->query->getString('type', 'all'),
            'category_id' => $request->query->getInt('category_id'),
            'sort' => $request->query->getString('sort', 'relevance'),
            'page' => max(1, $request->query->getInt('page', 1)),
            'per_page' => 12,
        ];
        try {
            $listing = $this->catalog->search($filters);
        } catch (InvalidArgumentException) {
            throw new NotFoundHttpException();
        }

        $this->register_csrf($this->session, 'token');
        return $this->render('public.quotes.catalog', [
            'quote_catalog' => $listing['data'],
            'quote_catalog_meta' => $listing['meta'],
            'quote_categories' => $this->catalog->categories(),
            'quote_filters' => $filters,
            'quote_cart_count' => $this->cartCount(),
            'csrf_token' => $this->data['csrf_token'],
        ]);
    }

    public function detail(string $slug): Response
    {
        $this->assertPublic();
        $item = $this->catalog->detail($slug);
        if ($item === null) {
            throw new NotFoundHttpException();
        }
        $this->register_csrf($this->session, 'token');
        return $this->render('public.quotes.detail', [
            'quote_item' => $item,
            'csrf_token' => $this->data['csrf_token'],
            'quote_cart_count' => $this->cartCount(),
        ]);
    }

    public function itemData(string $id): Response
    {
        $this->assertPublic();
        $itemId = filter_var($id, FILTER_VALIDATE_INT);
        $item = $itemId !== false && $itemId > 0
            ? $this->catalog->detailById((int) $itemId)
            : null;
        if ($item === null) {
            throw new NotFoundHttpException();
        }

        return $this->jsonResponse(['success' => true, 'data' => $item]);
    }

    public function cartPage(): Response
    {
        $this->assertPublic();
        $this->register_csrf($this->session, 'token');
        return $this->render('public.quotes.cart', [
            'csrf_token' => $this->data['csrf_token'],
            'quote_cart' => $this->cartPresentation(),
        ]);
    }

    public function requestPage(): Response
    {
        $this->assertPublic();
        if ($this->cartCount() === 0) {
            return new RedirectResponse('/quotes/catalog');
        }
        $this->register_csrf($this->session, 'token');
        return $this->render('public.quotes.request', [
            'csrf_token' => $this->data['csrf_token'],
            'quote_cart' => $this->cartPresentation(),
            'quote_require_phone' => $this->configuration->values()['require_phone'],
        ]);
    }

    public function confirmation(string $reference): Response
    {
        $this->assertPublic();
        $lastReference = $this->session->get('quotes.last_reference');
        if (!is_string($lastReference) || !hash_equals($lastReference, $reference)) {
            throw new NotFoundHttpException();
        }
        $quote = $this->quotes->findByReference($reference);
        if (!$quote instanceof QuoteRecord) {
            throw new NotFoundHttpException();
        }
        $lastAccess = $this->session->get('quotes.last_customer_access');
        $token = is_array($lastAccess) && ($lastAccess['reference'] ?? null) === $reference
            ? ($lastAccess['token'] ?? null)
            : null;
        $verificationUrl = $this->customerAccess->allows($quote, $token)
            ? $this->customerAccess->path($reference, $token)
            : null;
        $response = $this->render('public.quotes.confirmation', [
            'quote_reference' => $reference,
            'quote_customer_name' => (string) $quote->getAttribute('customer_name'),
            'quote_verification_url' => $verificationUrl,
        ]);
        $response->withHeader('Cache-Control', 'no-store, private');
        $response->withHeader('Referrer-Policy', 'no-referrer');
        $response->withHeader('X-Robots-Tag', 'noindex, nofollow');
        return $response;
    }

    public function verification(Request $request, string $reference): Response
    {
        $this->serviceState->assertEnabled();
        $quote = $this->quotes->findByReference($reference);
        $token = $request->query->get('token');
        if (!$quote instanceof QuoteRecord || !$this->customerAccess->allows($quote, $token)) {
            throw new NotFoundHttpException();
        }

        $responseVersions = [];
        foreach ($this->responses->versions((int) $quote->getAttribute('id')) as $response) {
            if (!in_array((string) $response->getAttribute('status'), ['sent', 'accepted', 'rejected'], true)) {
                continue;
            }
            $version = array_intersect_key($response->toArray(), array_flip([
                'id',
                'version',
                'status',
                'currency',
                'subtotal',
                'discount_total',
                'tax_total',
                'total',
                'terms',
                'valid_until',
                'sent_at',
            ]));
            $version['lines'] = array_map(
                static fn($line): array => array_intersect_key($line->toArray(), array_flip([
                    'item_name',
                    'item_reference',
                    'description',
                    'quantity',
                    'unit_price',
                    'discount_type',
                    'discount_value',
                    'tax_rate',
                    'tax_amount',
                    'line_subtotal',
                    'line_total',
                    'position',
                ])),
                $this->responses->lines((int) $response->getAttribute('id')),
            );
            $responseVersions[] = $version;
        }

        $this->register_csrf($this->session, 'token');
        $record = $quote->toArray();
        $publicQuote = array_intersect_key($record, array_flip([
            'reference',
            'customer_name',
            'customer_company',
            'customer_note',
            'desired_date',
            'currency',
            'subtotal',
            'discount_total',
            'tax_total',
            'total',
            'status',
            'created_at',
            'expires_at',
        ]));
        $quoteExpiry = $quote->getAttribute('expires_at');
        $quoteExpired = is_string($quoteExpiry) && strtotime($quoteExpiry . ' UTC') !== false
            && strtotime($quoteExpiry . ' UTC') < time();
        foreach ($responseVersions as &$version) {
            $validUntil = $version['valid_until'] ?? null;
            $version['can_accept'] = (string) ($version['status'] ?? '') === 'sent'
                && (string) ($publicQuote['status'] ?? '') === QuoteState::SENT
                && !$quoteExpired
                && (!is_string($validUntil) || $validUntil === '' || $validUntil >= gmdate('Y-m-d'));
        }
        unset($version);
        $response = $this->render('public.quotes.verification', [
            'quote_verification' => $publicQuote,
            'quote_items' => array_map(
                static fn(QuoteItemRecord $item): array => array_intersect_key($item->toArray(), array_flip([
                    'item_name',
                    'item_reference',
                    'description',
                    'quantity',
                    'unit_price',
                    'discount_type',
                    'discount_value',
                    'tax_rate',
                    'tax_amount',
                    'line_subtotal',
                    'line_total',
                    'position',
                ])),
                $this->quotes->items((int) $quote->getAttribute('id')),
            ),
            'quote_responses' => $responseVersions,
            'quote_access_token' => $token,
            'quote_accepted' => $request->query->get('accepted') === '1',
            'csrf_token' => $this->data['csrf_token'],
        ]);
        $response->withHeader('Cache-Control', 'no-store, private');
        $response->withHeader('Referrer-Policy', 'no-referrer');
        $response->withHeader('X-Robots-Tag', 'noindex, nofollow');
        return $response;
    }

    public function acceptResponse(Request $request, string $reference): Response
    {
        $this->serviceState->assertEnabled();
        $data = $this->payload($request);
        $token = $data['token'] ?? null;
        $responseId = filter_var($data['response_id'] ?? null, FILTER_VALIDATE_INT);
        $quote = $this->quotes->findByReference($reference);
        if (!$quote instanceof QuoteRecord || !$this->customerAccess->allows($quote, $token)) {
            throw new NotFoundHttpException();
        }
        if ($responseId === false || $responseId < 1) {
            return $this->acceptanceError(
                $request,
                'La proposition demandée est invalide.',
                422,
                $reference,
                (string) $token,
            );
        }

        try {
            $this->connection->transaction(function () use ($reference, $token, $responseId): void {
                $quote = $this->quotes->findByReference($reference);
                if (!$quote instanceof QuoteRecord || !$this->customerAccess->allows($quote, $token)) {
                    throw new NotFoundHttpException();
                }
                if ((string) $quote->getAttribute('status') !== QuoteState::SENT) {
                    throw new InvalidArgumentException('Le statut actuel du devis ne permet plus d’accepter une proposition.');
                }
                $quoteExpiry = $quote->getAttribute('expires_at');
                if (is_string($quoteExpiry) && strtotime($quoteExpiry . ' UTC') !== false
                    && strtotime($quoteExpiry . ' UTC') < time()) {
                    throw new InvalidArgumentException('La demande de devis a expiré.');
                }

                $proposal = $this->responses->find((int) $quote->getAttribute('id'), (int) $responseId);
                if ($proposal === null || (string) $proposal->getAttribute('status') !== 'sent') {
                    throw new InvalidArgumentException('Cette proposition n’est plus disponible pour acceptation.');
                }
                $validUntil = $proposal->getAttribute('valid_until');
                if (is_string($validUntil) && $validUntil !== '' && $validUntil < gmdate('Y-m-d')) {
                    throw new InvalidArgumentException('La date de validité de cette proposition est dépassée.');
                }

                $updated = QuoteRecord::query()
                    ->where('id', '=', (int) $quote->getAttribute('id'))
                    ->where('status', '=', QuoteState::SENT)
                    ->update([
                        'status' => QuoteState::ACCEPTED,
                        'updated_at' => gmdate('Y-m-d H:i:s'),
                    ]);
                if ($updated !== 1) {
                    throw new InvalidArgumentException('Le devis a déjà été mis à jour. Rechargez la page.');
                }
                $this->responses->acceptSentResponse(
                    (int) $quote->getAttribute('id'),
                    (int) $responseId,
                );
                $this->quotes->addHistory(
                    (int) $quote->getAttribute('id'),
                    null,
                    'customer_accepted_response',
                    'Le client a accepté la version ' . (int) $proposal->getAttribute('version') . '.',
                    null,
                    ['response_id' => (int) $responseId],
                );
            });
        } catch (InvalidArgumentException $exception) {
            return $this->acceptanceError($request, $exception->getMessage(), 409, $reference, (string) $token);
        }

        if (!$request->isJson()) {
            return new \Core\Http\RedirectResponse(
                '/quotes/verification/' . rawurlencode($reference)
                    . '?token=' . rawurlencode((string) $token) . '&accepted=1',
                303,
            );
        }
        return $this->jsonResponse([
            'success' => true,
            'message' => 'La proposition a été acceptée. Les autres versions en attente ont été refusées.',
        ]);
    }

    public function cartData(): Response
    {
        $this->assertPublic();
        return $this->jsonResponse(['success' => true, 'data' => $this->cartPresentation()]);
    }

    public function addCartItem(Request $request): Response
    {
        $this->assertPublic();
        $data = $this->payload($request);
        try {
            return $this->jsonResponse([
                'success' => true,
                'data' => $this->storeCartItem($data),
            ], 201);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonResponse(['success' => false, 'error' => $exception->getMessage()], 422);
        }
    }

    public function addCartItemFallback(Request $request): Response
    {
        $this->assertPublic();
        try {
            $this->storeCartItem($this->payload($request));
            return new RedirectResponse('/quotes/cart', 303);
        } catch (InvalidArgumentException $exception) {
            $message = htmlspecialchars($exception->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return new Response(
                '<!doctype html><html lang="fr"><meta charset="utf-8"><title>Demande de devis</title>'
                . '<main><h1>Impossible d’ajouter cette offre</h1><p>' . $message . '</p>'
                . '<p><a href="/quotes/catalog">Retour au catalogue</a></p></main></html>',
                422,
                ['Content-Type' => 'text/html; charset=UTF-8'],
            );
        }
    }

    public function updateCartItem(Request $request, string $lineId): Response
    {
        $this->assertPublic();
        if (preg_match('/^[a-f0-9]{64}$/D', $lineId) !== 1) {
            throw new NotFoundHttpException();
        }
        $data = $this->payload($request);
        $quantity = filter_var($data['quantity'] ?? null, FILTER_VALIDATE_FLOAT);
        $cart = $this->readCart();
        if (!isset($cart[$lineId])) {
            throw new NotFoundHttpException();
        }
        if ($quantity === false || !is_finite((float) $quantity) || $quantity <= 0 || $quantity > 1000000) {
            return $this->jsonResponse(['success' => false, 'error' => 'La quantité demandée est invalide.'], 422);
        }
        $cart[$lineId]['quantity'] = (float) $quantity;
        $this->writeCart($cart);
        return $this->jsonResponse(['success' => true, 'data' => $this->cartPresentation()]);
    }

    public function removeCartItem(string $lineId): Response
    {
        $this->assertPublic();
        if (preg_match('/^[a-f0-9]{64}$/D', $lineId) !== 1) {
            throw new NotFoundHttpException();
        }
        $cart = $this->readCart();
        if (!isset($cart[$lineId])) {
            throw new NotFoundHttpException();
        }
        unset($cart[$lineId]);
        $this->writeCart($cart);
        return $this->jsonResponse(['success' => true, 'data' => $this->cartPresentation()]);
    }

    private function assertPublic(): void
    {
        $this->serviceState->assertEnabled();
        $settings = $this->configuration->values();
        if (!$settings['public_requests_enabled']) {
            throw new NotFoundHttpException();
        }
        if (!$settings['allow_anonymous'] && $this->session->getUserId() === null) {
            throw new GateException();
        }
    }

    private function acceptanceError(
        Request $request,
        string $message,
        int $status,
        string $reference,
        string $token,
    ): Response
    {
        if ($request->isJson()) {
            return $this->jsonResponse(['success' => false, 'error' => $message], $status);
        }

        $escapedMessage = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $verificationUrl = '/quotes/verification/' . rawurlencode($reference) . '?token=' . rawurlencode($token);
        return new Response(
            '<!doctype html><html lang="fr"><meta charset="utf-8"><title>Suivi du devis</title>'
                . '<main><h1>Impossible d’accepter cette proposition</h1><p>' . $escapedMessage . '</p>'
                . '<p><a href="' . htmlspecialchars($verificationUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '">Retourner au suivi du devis</a></p></main></html>',
            $status,
            [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
                'Referrer-Policy' => 'no-referrer',
                'X-Robots-Tag' => 'noindex, nofollow',
            ],
        );
    }

    /** @param array<string, mixed> $data */
    private function render(string $view, array $data = []): Response
    {
        if (!$this->factory instanceof ViewFactory) {
            throw new \RuntimeException('La fabrique de vues n’est pas disponible.');
        }
        return new Response($this->factory->render($view, $data));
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

    /**
     * @param array<string, mixed> $data
     * @return list<array<string, mixed>>
     */
    private function storeCartItem(array $data): array
    {
        $id = filter_var($data['catalog_item_id'] ?? null, FILTER_VALIDATE_INT);
        $optionIds = $data['option_ids'] ?? [];
        if ($optionIds === []) {
            $optionIds = [];
            foreach ($data as $key => $value) {
                if ((str_starts_with((string) $key, 'option_group_')
                        || str_starts_with((string) $key, 'option-group-'))
                    && $value !== '') {
                    $optionIds[] = $value;
                }
            }
        }
        if ($id === false || $id < 1 || !is_array($optionIds) || !array_is_list($optionIds)) {
            throw new InvalidArgumentException('L’offre ou ses options sont invalides.');
        }

        $line = $this->catalog->normalizePublicItems([[
            'catalog_item_id' => $id,
            'quantity' => $data['quantity'] ?? 1,
            'option_ids' => $optionIds,
        ]])[0];
        $cart = $this->readCart();
        $sortedOptions = array_map('intval', $optionIds);
        sort($sortedOptions, SORT_NUMERIC);
        $lineId = hash('sha256', $id . ':' . implode(',', $sortedOptions));
        if (isset($cart[$lineId])) {
            $quantity = (float) $cart[$lineId]['quantity'] + (float) $line['quantity'];
            if ($quantity > 1000000) {
                throw new InvalidArgumentException('La quantité totale demandée dépasse la limite autorisée.');
            }
            $cart[$lineId]['quantity'] = $quantity;
        } else {
            $cart[$lineId] = [
                'catalog_item_id' => $id,
                'quantity' => (float) $line['quantity'],
                'option_ids' => $sortedOptions,
            ];
        }
        $this->writeCart($cart);

        return $this->cartPresentation();
    }

    /**
     * @return array<string, array{catalog_item_id: int, quantity: float, option_ids: list<int>}>
     */
    private function readCart(): array
    {
        $cart = $this->session->get('quotes.cart', []);
        if (!is_array($cart)) {
            throw new \RuntimeException('Le panier de devis en session est invalide.');
        }
        foreach ($cart as $lineId => $line) {
            if (!is_string($lineId) || !is_array($line)
                || !isset($line['catalog_item_id'], $line['quantity'])
                || !is_array($line['option_ids'] ?? null)) {
                throw new \RuntimeException('Une ligne du panier de devis en session est invalide.');
            }
        }
        return $cart;
    }

    /** @param array<string, mixed> $cart */
    private function writeCart(array $cart): void
    {
        $this->session->set('quotes.cart', $cart);
    }

    /** @return list<array<string, mixed>> */
    private function cartPresentation(): array
    {
        $cart = $this->readCart();
        $lines = [];
        foreach ($cart as $lineId => $stored) {
            $item = $this->catalog->findActive((int) $stored['catalog_item_id']);
            if ($item === null) {
                $lines[] = [
                    'line_id' => $lineId,
                    'catalog_item_id' => (int) $stored['catalog_item_id'],
                    'quantity' => (float) $stored['quantity'],
                    'unavailable' => true,
                    'name' => 'Offre indisponible',
                    'unit_price' => '0.00',
                    'currency' => 'MAD',
                ];
                continue;
            }

            try {
                $normalized = $this->catalog->normalizePublicItems([[
                    'catalog_item_id' => (int) $stored['catalog_item_id'],
                    'quantity' => $stored['quantity'],
                    'option_ids' => $stored['option_ids'],
                ]])[0];
                $options = json_decode((string) $normalized['options_snapshot'], true, 512, JSON_THROW_ON_ERROR);
            } catch (InvalidArgumentException) {
                $lines[] = [
                    'line_id' => $lineId,
                    'catalog_item_id' => (int) $stored['catalog_item_id'],
                    'quantity' => (float) $stored['quantity'],
                    'unavailable' => true,
                    'name' => (string) $item->getAttribute('name'),
                    'unit_price' => '0.00',
                    'currency' => (string) $item->getAttribute('currency'),
                    'reason' => 'Une option sélectionnée n’est plus disponible.',
                ];
                continue;
            }
            $data = $item->toArray();
            $lines[] = [
                'line_id' => $lineId,
                'catalog_item_id' => (int) $item->getAttribute('id'),
                'name' => (string) $item->getAttribute('name'),
                'item_type' => (string) $item->getAttribute('item_type'),
                'quantity' => (float) $stored['quantity'],
                'option_ids' => $stored['option_ids'],
                'selected_options' => $options,
                'unit_price' => (string) $normalized['unit_price'],
                'currency' => (string) $item->getAttribute('currency'),
                'image_url' => $item->getAttribute('image_url'),
                'unavailable' => false,
                'description' => $item->getAttribute('short_description'),
            ];
        }
        return $lines;
    }

    private function cartCount(): int
    {
        return count($this->readCart());
    }
}
