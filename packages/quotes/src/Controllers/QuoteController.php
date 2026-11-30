<?php

declare(strict_types=1);

namespace NM\Services\Quotes\Controllers;

use App\Models\User;
use App\Services\Mail;
use NM\Services\Quotes\Models\QuoteRecord;
use Core\Mail\MailException;
use NM\Services\Quotes\Quotes\QuotePdfService;
use NM\Services\Quotes\Quotes\QuoteRepository;
use NM\Services\Quotes\Quotes\QuoteService;
use NM\Services\Quotes\Quotes\QuoteServiceState;
use Core\Exceptions\Http\GateException;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Database\Connection;
use Core\View\ViewFactory;
use App\Helpers\NavbarFactory;
use NM\Services\Quotes\Quotes\QuoteConfigurationStore;
use NM\Services\Quotes\Quotes\QuoteAttachmentService;
use NM\Services\Quotes\Quotes\QuoteCatalogService;
use NM\Services\Quotes\Quotes\QuoteCustomerAccess;
use NM\Services\Quotes\Quotes\QuoteResponseService;
use InvalidArgumentException;
use RuntimeException;

final class QuoteController extends Controller
{
    public function __construct(
        private readonly SessionInterface $session,
        private readonly QuoteService $quotes,
        private readonly QuoteRepository $repository,
        private readonly QuotePdfService $pdf,
        private readonly QuoteServiceState $serviceState,
        private readonly QuoteConfigurationStore $configuration,
        private readonly QuoteCatalogService $catalog,
        private readonly QuoteResponseService $responses,
        private readonly QuoteAttachmentService $attachments,
        private readonly QuoteCustomerAccess $customerAccess,
        private readonly Connection $connection,
        private readonly ?ViewFactory $factory = null,
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->requireQuoteUser(
            'quotes.view',
            'quotes.create',
            'quotes.update',
            'quotes.manage_responses',
            'quotes.manage_items',
            'quotes.manage_status',
            'quotes.manage_internal_notes',
            'quotes.delete',
            'quotes.export_pdf',
            'quotes.export_csv',
        );
        $this->assertEnabled();
        if (!$this->factory instanceof ViewFactory) {
            throw new \RuntimeException('La fabrique de vues n’est pas disponible.');
        }
        $this->register_csrf($this->session, 'token');
        $configuration = $this->configuration->values();
        $mailEnabled = (new Mail($this->factory))->isEnabled();
        return new Response($this->factory->renderWithLayout('app', 'dashboard', [
            'title' => 'Devis',
            'csrf_token' => (new \Core\Security\CsrfTokenManager($this->session, self::TOKEN_NAME))->generateToken(),
            'user' => $user->toArray(),
            'navelements' => NavbarFactory::navbar($user),
            'admin_permissions' => $user->effectivePermissions('string'),
            'content_name' => 'dashboard.quotes',
            'activeNavTab' => 'quotes',
            'showHome' => true,
            'breadcrumbs' => [['label' => 'Ventes'], ['label' => 'Devis']],
            'pdf_enabled' => $configuration['pdf_enabled'],
            'csv_enabled' => $configuration['csv_enabled'],
            'email_enabled' => $mailEnabled,
            'can_update' => $user->isSuper() || $user->hasPermission('quotes.update'),
            'can_manage_items' => $user->isSuper() || $user->hasPermission('quotes.manage_items'),
            'can_manage_status' => $user->isSuper() || $user->hasPermission('quotes.manage_status'),
            'can_manage_internal_notes' => $user->isSuper() || $user->hasPermission('quotes.manage_internal_notes'),
            'can_manage_responses' => $user->isSuper() || $user->hasPermission('quotes.manage_responses'),
            'can_manage_catalog' => $user->isSuper() || $user->hasPermission('quotes.catalog.manage'),
            'can_delete' => $user->isSuper() || $user->hasPermission('quotes.delete'),
            'can_export_pdf' => $user->isSuper() || $user->hasPermission('quotes.export_pdf'),
            'can_export_csv' => $user->isSuper() || $user->hasPermission('quotes.export_csv'),
        ]));
    }

    public function submit(Request $request): Response
    {
        $this->assertEnabled();
        $this->register_csrf($this->session);
        $data = $request->isJson() ? $request->json() : $request->request->all();
        if (!is_array($data)) {
            return $this->jsonResponse(['success' => false, 'error' => 'Payload invalide.'], 422);
        }
        $token = $data[self::TOKEN_NAME] ?? null;
        if (is_string($token) && !$this->csrfManager->validateToken($token)) {
            return $this->jsonResponse(['success' => false, 'error' => 'Jeton CSRF invalide.'], 419);
        }
        $items = $data['items'] ?? $this->session->get('quotes.cart', null);
        if (!is_array($items) || $items === []) {
            return $this->jsonResponse(['success' => false, 'error' => 'Au moins une ligne est requise.'], 422);
        }

        try {
            $sessionUserId = $this->session->getUserId();
            $userId = $sessionUserId === null ? null : (int) $sessionUserId;
            $normalizedItems = $this->catalog->normalizePublicItems(array_values($items));
            $uploads = $this->attachments->validateUploads($request->file('attachments'));
            [$quote, $customerToken] = $this->connection->transaction(function () use (
                $data,
                $normalizedItems,
                $userId,
                $uploads,
            ): array {
                $created = $this->quotes->create($data, $normalizedItems, $userId);
                $this->attachments->storeForQuote((int) $created->getAttribute('id'), $uploads);
                return [$created, $this->customerAccess->issue($created)];
            });
            $reference = (string) $quote->getAttribute('reference');
            $this->session->set('quotes.last_reference', $reference);
            $this->session->set('quotes.last_customer_access', [
                'reference' => $reference,
                'token' => $customerToken,
            ]);
            $this->session->delete('quotes.cart');
            $notifications = $this->sendNewQuoteNotifications($quote, $customerToken);
            return $this->jsonResponse([
                'success' => true,
                'reference' => $quote->getAttribute('reference'),
                'confirmation_url' => '/quotes/request/' . rawurlencode((string) $quote->getAttribute('reference')) . '/confirmation',
                'notifications' => $notifications,
                'quote' => [
                    'id' => (int) $quote->getAttribute('id'),
                    'reference' => (string) $quote->getAttribute('reference'),
                    'status' => (string) $quote->getAttribute('status'),
                    'subtotal' => (string) $quote->getAttribute('subtotal'),
                    'discount_total' => (string) $quote->getAttribute('discount_total'),
                    'tax_total' => (string) $quote->getAttribute('tax_total'),
                    'total' => (string) $quote->getAttribute('total'),
                    'currency' => (string) $quote->getAttribute('currency'),
                    'created_at' => (string) $quote->getAttribute('created_at'),
                ],
            ], 201);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'error' => $exception->getMessage(),
            ], 422);
        }
    }

    public function search(Request $request): Response
    {
        $this->assertEnabled();
        $term = $request->query->get('term');
        $category = $request->query->getInt('category_id');
        $brand = $request->query->getInt('brand_id');
        $limit = $request->query->getInt('limit', 20);
        try {
            $listing = $this->catalog->search([
                'term' => is_string($term) ? $term : null,
                'category_id' => $category > 0 ? $category : null,
                'page' => 1,
                'per_page' => $limit,
            ]);
            $results = array_map(function (array $item): array {
                return $this->catalog->detailById((int) $item['id']) ?? $item;
            }, $listing['data']);
            return $this->jsonResponse(['success' => true, 'data' => $results]);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonResponse(['success' => false, 'error' => $exception->getMessage()], 422);
        }
    }

    public function data(Request $request): Response
    {
        $user = $this->requireQuoteUser(
            'quotes.view',
            'quotes.create',
            'quotes.update',
            'quotes.manage_responses',
            'quotes.manage_items',
            'quotes.manage_status',
            'quotes.manage_internal_notes',
            'quotes.delete',
            'quotes.export_pdf',
            'quotes.export_csv',
        );
        $this->assertEnabled();
        $status = $request->query->getString('status', 'all');
        $term = trim($request->query->getString('term'));
        $page = max(1, $request->query->getInt('page', 1));
        $perPage = min(100, max(1, $request->query->getInt('per_page', 20)));

        $query = QuoteRecord::query();
        if ($status !== '' && $status !== 'all') {
            $query->where('status', '=', $status);
        }
        if ($term !== '') {
            $query->where(function ($builder) use ($term): void {
                $builder->where('reference', 'LIKE', '%' . $term . '%')
                    ->orWhere('customer_name', 'LIKE', '%' . $term . '%')
                    ->orWhere('customer_email', 'LIKE', '%' . $term . '%');
            });
        }
        $total = $query->count();
        $quotes = $query->orderBy('created_at', 'DESC')->orderBy('id', 'DESC')
            ->offset(($page - 1) * $perPage)->limit($perPage)->get();

        $data = array_map(static function (QuoteRecord $quote) use ($user): array {
            $attributes = $quote->toArray();
            unset($attributes['customer_access_token_hash']);
            if (!$user->isSuper() && !$user->hasPermission('quotes.manage_internal_notes')) {
                unset($attributes['internal_note']);
            }
            return $attributes;
        }, $quotes);

        return $this->jsonResponse([
            'success' => true,
            'data' => $data,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'pages' => max(1, (int) ceil($total / $perPage)),
            ],
        ]);
    }

    public function detail(Request $request): Response
    {
        $user = $this->requireQuoteUser(
            'quotes.view',
            'quotes.create',
            'quotes.update',
            'quotes.manage_responses',
            'quotes.manage_items',
            'quotes.manage_status',
            'quotes.manage_internal_notes',
            'quotes.delete',
            'quotes.export_pdf',
            'quotes.export_csv',
        );
        $this->assertEnabled();
        $id = $request->query->getInt('id');
        $quote = $id > 0 ? $this->repository->find($id) : null;
        if (!$quote instanceof QuoteRecord) {
            throw new NotFoundHttpException();
        }

        $attributes = $quote->toArray();
        unset($attributes['customer_access_token_hash']);
        if (!$user->isSuper() && !$user->hasPermission('quotes.manage_internal_notes')) {
            unset($attributes['internal_note']);
        }

        $history = array_map(
            static fn(\NM\Services\Quotes\Models\QuoteHistoryRecord $entry): array => $entry->toArray(),
            $this->repository->history($id),
        );
        if (!$user->isSuper() && !$user->hasPermission('quotes.manage_internal_notes')) {
            foreach ($history as &$entry) {
                unset($entry['old_values'], $entry['new_values']);
            }
            unset($entry);
        }

        return $this->jsonResponse([
            'success' => true,
            'data' => [
                'quote' => $attributes,
                'items' => array_map(
                    static fn(\NM\Services\Quotes\Models\QuoteItemRecord $item): array => $item->toArray(),
                    $this->repository->items($id),
                ),
                'attachments' => array_map(
                    static function (\NM\Services\Quotes\Models\QuoteRequestAttachment $attachment): array {
                        $data = $attachment->toArray();
                        unset($data['storage_path']);
                        return $data;
                    },
                    $this->attachments->forQuote($id),
                ),
                'responses' => array_map(function (\NM\Services\Quotes\Models\QuoteResponse $response): array {
                    $data = $response->toArray();
                    $data['lines'] = array_map(
                        static fn(\NM\Services\Quotes\Models\QuoteResponseLine $line): array => $line->toArray(),
                        $this->responses->lines((int) $response->getAttribute('id')),
                    );
                    return $data;
                }, $this->responses->versions($id)),
                'history' => $history,
            ],
        ]);
    }

    public function update(Request $request): Response
    {
        $user = $this->requireQuoteUser('quotes.update');
        $this->assertEnabled();
        $data = $request->isJson() ? $request->json() : $request->request->all();
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $quote = $id !== false && $id > 0 ? $this->repository->find((int) $id) : null;
        if (!$quote instanceof QuoteRecord) {
            throw new NotFoundHttpException();
        }

        $fields = [
            'customer_name',
            'customer_email',
            'customer_phone',
            'customer_company',
            'customer_address',
            'customer_note',
            'currency',
            'expires_at',
            'desired_date',
            'customer_budget',
        ];
        $attributes = array_intersect_key($data, array_flip($fields));
        if (array_key_exists('internal_note', $data)) {
            if (!$user->isSuper() && !$user->hasPermission('quotes.manage_internal_notes')) {
                throw new GateException();
            }
            $attributes['internal_note'] = $data['internal_note'];
        }

        $items = null;
        if (array_key_exists('items', $data)) {
            if (!$user->isSuper() && !$user->hasPermission('quotes.manage_items')) {
                throw new GateException();
            }
            if (!is_array($data['items']) || !array_is_list($data['items'])) {
                return $this->jsonResponse(['success' => false, 'error' => 'La liste des lignes est invalide.'], 422);
            }
            $items = $data['items'];
        }

        try {
            $updated = $this->quotes->update($quote, $attributes, $items, (int) $this->session->getUserId());
            $updatedAttributes = $updated->toArray();
            unset($updatedAttributes['customer_access_token_hash']);
            if (!$user->isSuper() && !$user->hasPermission('quotes.manage_internal_notes')) {
                unset($updatedAttributes['internal_note']);
            }
            return $this->jsonResponse([
                'success' => true,
                'data' => [
                    'quote' => $updatedAttributes,
                    'items' => array_map(
                        static fn(\NM\Services\Quotes\Models\QuoteItemRecord $item): array => $item->toArray(),
                        $this->repository->items((int) $updated->getAttribute('id')),
                    ),
                ],
            ]);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonResponse(['success' => false, 'error' => $exception->getMessage()], 422);
        }
    }

    public function email(Request $request): Response
    {
        $this->requireQuoteUser('quotes.update');
        $this->assertEnabled();
        $data = $request->isJson() ? $request->json() : $request->request->all();
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $quote = $id !== false && $id > 0 ? $this->repository->find((int) $id) : null;
        if (!$quote instanceof QuoteRecord) {
            throw new NotFoundHttpException();
        }

        if (!is_string($data['subject'] ?? null) || !is_string($data['message'] ?? null)) {
            return $this->jsonResponse(['success' => false, 'error' => 'Le sujet et le message sont obligatoires.'], 422);
        }
        $subject = trim($data['subject']);
        $message = trim($data['message']);
        if ($subject === '' || strlen($subject) > 190 || str_contains($subject, "\r") || str_contains($subject, "\n")) {
            return $this->jsonResponse(['success' => false, 'error' => 'L’objet du courriel est invalide.'], 422);
        }
        if ($message === '' || strlen($message) > 5000) {
            return $this->jsonResponse(['success' => false, 'error' => 'Le message doit contenir au maximum 5 000 caractères.'], 422);
        }

        $mail = new Mail($this->factory);
        if (!$mail->isEnabled()) {
            return $this->jsonResponse(['success' => false, 'error' => 'La messagerie n’est pas activée ou configurée.'], 422);
        }
        $from = trim((string) env('MAIL_FROM_ADDRESS', ''));
        if ($from === '') {
            $fromKey = Mail::userName();
            $from = $fromKey === '' ? '' : trim((string) env($fromKey, ''));
        }
        $recipient = (string) $quote->getAttribute('customer_email');
        if (filter_var($from, FILTER_VALIDATE_EMAIL) === false
            || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            return $this->jsonResponse(['success' => false, 'error' => 'L’adresse d’expéditeur ou du client est invalide.'], 422);
        }
        if (!$this->customerAccess->isConfigured()) {
            return $this->jsonResponse([
                'success' => false,
                'error' => 'Configurez APP_URL avec l’adresse publique du site avant d’envoyer un lien client.',
            ], 422);
        }

        $escapedMessage = nl2br(htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        $escapedName = htmlspecialchars(
            (string) $quote->getAttribute('customer_name'),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        $reference = (string) $quote->getAttribute('reference');
        $text = 'Bonjour ' . (string) $quote->getAttribute('customer_name')
            . ",\n\n{$message}\n\nRéférence de votre devis : {$reference}";
        $oldAccessHash = $quote->getAttribute('customer_access_token_hash');
        $customerToken = $this->customerAccess->issue($quote);
        $verificationUrl = $this->customerAccess->url(
            (string) $quote->getAttribute('reference'),
            $customerToken,
        );
        $escapedVerificationUrl = htmlspecialchars($verificationUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $text = rtrim($text) . "\n\nSuivez votre demande et consultez les propositions : {$verificationUrl}";
        $html = '<p>Bonjour ' . $escapedName . ',</p><p>' . $escapedMessage . '</p>'
            . '<p>Référence de votre devis : <strong>'
            . htmlspecialchars($reference, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</strong></p><p><a href="' . $escapedVerificationUrl
            . '">Suivre votre demande et consulter les propositions</a></p>';

        try {
            $mail->send($mail->make($from, $recipient, $subject, $html, $text));
        } catch (MailException $exception) {
            $this->restoreCustomerAccessHash($quote, $oldAccessHash);
            return $this->jsonResponse(['success' => false, 'error' => $exception->getMessage()], 422);
        }

        $this->repository->addHistory(
            (int) $quote->getAttribute('id'),
            (int) $this->session->getUserId(),
            'email_sent',
            'Courriel envoyé au client.',
            null,
            ['sent' => true],
        );

        return $this->jsonResponse(['success' => true, 'message' => 'Le courriel a été envoyé au client.']);
    }

    public function saveResponse(Request $request): Response
    {
        $this->requireQuoteUser('quotes.manage_responses');
        $this->assertEnabled();
        $data = $request->isJson() ? $request->json() : $request->request->all();
        $quoteId = filter_var($data['quote_id'] ?? null, FILTER_VALIDATE_INT);
        $responseId = isset($data['response_id']) && $data['response_id'] !== ''
            ? filter_var($data['response_id'], FILTER_VALIDATE_INT)
            : null;
        $quote = $quoteId !== false && $quoteId > 0 ? $this->repository->find((int) $quoteId) : null;
        if (!$quote instanceof QuoteRecord) {
            throw new NotFoundHttpException();
        }
        if ($responseId === false || ($responseId !== null && $responseId < 1)
            || !is_array($data['lines'] ?? null) || !array_is_list($data['lines'])) {
            return $this->jsonResponse(['success' => false, 'error' => 'La version ou ses lignes sont invalides.'], 422);
        }

        try {
            $userId = $this->session->getUserId();
            $response = $this->responses->saveDraft(
                $quote,
                $data['lines'],
                $data,
                $responseId === null ? null : (int) $responseId,
                $userId === null ? null : (int) $userId,
            );
            return $this->jsonResponse([
                'success' => true,
                'data' => $response->toArray(),
                'lines' => array_map(
                    static fn(\NM\Services\Quotes\Models\QuoteResponseLine $line): array => $line->toArray(),
                    $this->responses->lines((int) $response->getAttribute('id')),
                ),
            ], $responseId === null ? 201 : 200);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonResponse(['success' => false, 'error' => $exception->getMessage()], 422);
        }
    }

    public function sendResponse(Request $request): Response
    {
        $this->requireQuoteUser('quotes.manage_responses');
        $this->assertEnabled();
        $data = $request->isJson() ? $request->json() : $request->request->all();
        $quoteId = filter_var($data['quote_id'] ?? null, FILTER_VALIDATE_INT);
        $responseId = filter_var($data['response_id'] ?? null, FILTER_VALIDATE_INT);
        $quote = $quoteId !== false && $quoteId > 0 ? $this->repository->find((int) $quoteId) : null;
        $response = $quote instanceof QuoteRecord && $responseId !== false && $responseId > 0
            ? $this->responses->find((int) $quote->getAttribute('id'), (int) $responseId)
            : null;
        if (!$quote instanceof QuoteRecord || !$response instanceof \NM\Services\Quotes\Models\QuoteResponse) {
            throw new NotFoundHttpException();
        }
        if (!in_array((string) $quote->getAttribute('status'), [
            \NM\Services\Quotes\Quotes\Domain\QuoteState::NEW,
            \NM\Services\Quotes\Quotes\Domain\QuoteState::IN_PROGRESS,
            \NM\Services\Quotes\Quotes\Domain\QuoteState::SENT,
        ], true)) {
            return $this->jsonResponse(['success' => false, 'error' => 'Le statut actuel du devis ne permet pas l’envoi d’une offre.'], 422);
        }

        $mail = new Mail($this->factory);
        if (!$mail->isEnabled()) {
            return $this->jsonResponse(['success' => false, 'error' => 'La messagerie n’est pas activée ou configurée.'], 422);
        }
        $from = $this->mailFromAddress();
        $recipient = (string) $quote->getAttribute('customer_email');
        if (filter_var($from, FILTER_VALIDATE_EMAIL) === false
            || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            return $this->jsonResponse(['success' => false, 'error' => 'L’adresse d’expéditeur ou du client est invalide.'], 422);
        }
        if (!$this->customerAccess->isConfigured()) {
            return $this->jsonResponse([
                'success' => false,
                'error' => 'Configurez APP_URL avec l’adresse publique du site avant d’envoyer un lien client.',
            ], 422);
        }

        $pdf = $this->pdf->renderResponse($quote, $response, $this->responses->lines((int) $response->getAttribute('id')));
        $temporaryPath = tempnam(sys_get_temp_dir(), 'quote-response-');
        if ($temporaryPath === false || file_put_contents($temporaryPath, $pdf) === false) {
            if (is_string($temporaryPath) && is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
            throw new RuntimeException('Impossible de préparer le PDF de la réponse.');
        }

        $reference = (string) $quote->getAttribute('reference');
        $version = (int) $response->getAttribute('version');
        $oldAccessHash = $quote->getAttribute('customer_access_token_hash');
        $customerToken = $this->customerAccess->issue($quote);
        $verificationUrl = $this->customerAccess->url($reference, $customerToken);
        $subject = 'Votre proposition ' . $reference . ' — version ' . $version;
        $text = 'Bonjour ' . (string) $quote->getAttribute('customer_name')
            . ",\n\nVeuillez trouver en pièce jointe notre proposition commerciale "
            . $reference . ' (version ' . $version . ').'
            . "\n\nConsultez et acceptez votre proposition : {$verificationUrl}";
        $html = '<p>Bonjour ' . htmlspecialchars(
            (string) $quote->getAttribute('customer_name'),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        ) . ',</p><p>Veuillez trouver en pièce jointe notre proposition commerciale '
            . '<strong>' . htmlspecialchars($reference, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</strong> (version ' . $version . ').</p>'
            . '<p><a href="' . htmlspecialchars($verificationUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '">Consulter et accepter votre proposition</a></p>';
        try {
            $message = $mail->make($from, $recipient, $subject, $html, $text)
                ->attach($temporaryPath, 'proposition-' . $reference . '-v' . $version . '.pdf', 'application/pdf');
            $mail->send($message);
        } catch (MailException $exception) {
            $this->restoreCustomerAccessHash($quote, $oldAccessHash);
            return $this->jsonResponse(['success' => false, 'error' => $exception->getMessage()], 422);
        } finally {
            if (is_file($temporaryPath) && !unlink($temporaryPath)) {
                throw new RuntimeException('Impossible de supprimer le fichier temporaire de la réponse.');
            }
        }

        $this->connection->transaction(function () use ($quote, $response): void {
            $status = (string) $quote->getAttribute('status');
            if ($status === \NM\Services\Quotes\Quotes\Domain\QuoteState::NEW) {
                $quote = $this->quotes->transition(
                    $quote,
                    \NM\Services\Quotes\Quotes\Domain\QuoteState::IN_PROGRESS,
                    (int) $this->session->getUserId(),
                );
            }
            if ((string) $quote->getAttribute('status') === \NM\Services\Quotes\Quotes\Domain\QuoteState::IN_PROGRESS) {
                $quote = $this->quotes->transition(
                    $quote,
                    \NM\Services\Quotes\Quotes\Domain\QuoteState::SENT,
                    (int) $this->session->getUserId(),
                );
            }
            $this->responses->markSent($response);
            $this->repository->addHistory(
                (int) $quote->getAttribute('id'),
                (int) $this->session->getUserId(),
                'response_sent',
                'Une version de la proposition commerciale a été envoyée au client.',
                null,
                ['response_id' => (int) $response->getAttribute('id'), 'version' => (int) $response->getAttribute('version')],
            );
        });

        return $this->jsonResponse(['success' => true, 'message' => 'La proposition chiffrée a été envoyée au client.']);
    }

    public function responsePdf(Request $request): Response
    {
        $this->requireQuoteUser('quotes.view', 'quotes.export_pdf', 'quotes.manage_responses');
        $this->assertEnabled();
        if (!$this->configuration->values()['pdf_enabled']) {
            throw new GateException();
        }
        $quoteId = $request->query->getInt('quote_id');
        $responseId = $request->query->getInt('response_id');
        $quote = $quoteId > 0 ? $this->repository->find($quoteId) : null;
        $response = $quote instanceof QuoteRecord
            ? $this->responses->find($quoteId, $responseId)
            : null;
        if (!$quote instanceof QuoteRecord || !$response instanceof \NM\Services\Quotes\Models\QuoteResponse) {
            throw new NotFoundHttpException();
        }
        return new Response($this->pdf->renderResponse($quote, $response, $this->responses->lines($responseId)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="proposition-' . $quote->getAttribute('reference')
                . '-v' . (int) $response->getAttribute('version') . '.pdf"',
        ]);
    }

    public function attachment(Request $request, string $attachmentId): Response
    {
        $this->requireQuoteUser(
            'quotes.view',
            'quotes.create',
            'quotes.update',
            'quotes.manage_responses',
            'quotes.manage_items',
            'quotes.manage_status',
            'quotes.manage_internal_notes',
            'quotes.delete',
            'quotes.export_pdf',
            'quotes.export_csv',
        );
        $this->assertEnabled();
        $id = filter_var($attachmentId, FILTER_VALIDATE_INT);
        $attachment = $id !== false && $id > 0 ? $this->attachments->find((int) $id) : null;
        if (!$attachment instanceof \NM\Services\Quotes\Models\QuoteRequestAttachment) {
            throw new NotFoundHttpException();
        }
        $quote = $this->repository->find((int) $attachment->getAttribute('quote_id'));
        if (!$quote instanceof QuoteRecord) {
            throw new NotFoundHttpException();
        }
        $path = $this->attachments->absolutePath($attachment);
        if (!is_file($path) || !is_readable($path)) {
            throw new NotFoundHttpException();
        }
        $contents = file_get_contents($path);
        if (!is_string($contents)) {
            throw new RuntimeException('Impossible de lire la pièce jointe du devis.');
        }
        $name = basename((string) $attachment->getAttribute('original_name'));
        $fallbackName = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?: 'piece-jointe';
        return new Response($contents, 200, [
            'Content-Type' => (string) $attachment->getAttribute('mime_type'),
            'Content-Length' => (string) strlen($contents),
            'Content-Disposition' => 'attachment; filename="' . $fallbackName
                . '"; filename*=UTF-8\'\'' . rawurlencode($name),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function updateStatus(Request $request): Response
    {
        $this->requireQuoteUser('quotes.manage_status');
        $this->assertEnabled();
        $data = $request->isJson() ? $request->json() : $request->request->all();
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $status = is_string($data['status'] ?? null) ? (string) $data['status'] : '';
        $quote = $id === false ? null : $this->repository->find((int) $id);
        if (!$quote instanceof QuoteRecord) {
            throw new NotFoundHttpException();
        }
        $userId = $this->session->getUserId();
        try {
            $updated = $this->connection->transaction(function () use ($quote, $status, $userId): QuoteRecord {
                $updated = $this->quotes->transition($quote, $status, $userId);
                if ($status === \NM\Services\Quotes\Quotes\Domain\QuoteState::ACCEPTED) {
                    $this->responses->markAcceptedForQuote((int) $quote->getAttribute('id'));
                }
                return $updated;
            });
            $attributes = $updated->toArray();
            unset($attributes['customer_access_token_hash']);
            return $this->jsonResponse(['success' => true, 'data' => $attributes]);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonResponse(['success' => false, 'error' => $exception->getMessage()], 422);
        }
    }

    public function delete(Request $request): Response
    {
        $this->requireQuoteUser('quotes.delete');
        $this->assertEnabled();
        $data = $request->isJson() ? $request->json() : $request->request->all();
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        $quote = $id !== false && $id > 0 ? $this->repository->find((int) $id) : null;
        if (!$quote instanceof QuoteRecord) {
            throw new NotFoundHttpException();
        }

        $attachments = $this->attachments->forQuote((int) $quote->getAttribute('id'));
        $this->connection->transaction(fn() => $this->repository->delete($quote));
        $this->attachments->deleteStoredFiles($attachments);

        return $this->jsonResponse(['success' => true, 'message' => 'Le devis a été supprimé définitivement.']);
    }

    public function pdf(Request $request): Response
    {
        $this->requireQuoteUser('quotes.view', 'quotes.export_pdf');
        $this->assertEnabled();
        if (!$this->configuration->values()['pdf_enabled']) {
            throw new GateException();
        }
        $id = $request->query->getInt('id');
        $quote = $this->repository->find($id);
        if (!$quote instanceof QuoteRecord) {
            throw new NotFoundHttpException();
        }
        $document = $this->pdf->render($quote);
        return new Response($document, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="devis-' . $quote->getAttribute('reference') . '.pdf"',
        ]);
    }

    public function csv(Request $request): Response
    {
        $this->requireQuoteUser('quotes.view', 'quotes.export_csv');
        $this->assertEnabled();
        if (!$this->configuration->values()['csv_enabled']) {
            throw new GateException();
        }
        $requestedId = $request->query->get('id');
        if ($requestedId !== null && $requestedId !== '') {
            $id = filter_var($requestedId, FILTER_VALIDATE_INT);
            $quote = $id !== false && $id > 0 ? $this->repository->find((int) $id) : null;
            if (!$quote instanceof QuoteRecord) {
                throw new NotFoundHttpException();
            }
            $quotes = [$quote];
        } else {
            $quotes = QuoteRecord::query()->orderBy('created_at', 'DESC')->limit(5000)->get();
        }

        $lines = [[
            'Référence', 'Nom', 'E-mail', 'Téléphone', 'Statut', 'Création',
            'Sous-total', 'Remises', 'Taxes', 'Total', 'Devise',
        ]];
        foreach ($quotes as $row) {
            $values = [
                $row->getAttribute('reference'), $row->getAttribute('customer_name'),
                $row->getAttribute('customer_email'), $row->getAttribute('customer_phone'),
                $row->getAttribute('status'), $row->getAttribute('created_at'),
                $row->getAttribute('subtotal'), $row->getAttribute('discount_total'),
                $row->getAttribute('tax_total'), $row->getAttribute('total'),
                $row->getAttribute('currency'),
            ];
            $lines[] = array_map(static fn(mixed $value): string => self::csvValue($value), $values);
        }
        $csv = "\xEF\xBB\xBF";
        foreach ($lines as $line) {
            $csv .= implode(';', $line) . "\r\n";
        }
        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="devis.csv"',
        ]);
    }

    /** @return array{customer: string, admin: string} */
    private function sendNewQuoteNotifications(QuoteRecord $quote, string $customerToken): array
    {
        $mail = new Mail($this->factory);
        if (!$mail->isEnabled()) {
            return ['customer' => 'disabled', 'admin' => 'disabled'];
        }

        $from = $this->mailFromAddress();
        if (filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
            return ['customer' => 'invalid_sender', 'admin' => 'invalid_sender'];
        }
        $reference = (string) $quote->getAttribute('reference');
        $customerName = (string) $quote->getAttribute('customer_name');
        $customerEmail = (string) $quote->getAttribute('customer_email');
        $escapedName = htmlspecialchars($customerName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escapedReference = htmlspecialchars($reference, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $confirmationUrl = rtrim((string) env('APP_URL', ''), '/')
            . '/quotes/request/' . rawurlencode($reference) . '/confirmation';
        $siteUrlConfigured = $this->customerAccess->isConfigured();
        $verificationUrl = $siteUrlConfigured ? $this->customerAccess->url($reference, $customerToken) : '';

        $customerStatus = $siteUrlConfigured ? 'sent' : 'invalid_site_url';
        if ($customerStatus === 'sent') {
            try {
                $mail->send($mail->make(
                    $from,
                    $customerEmail,
                    'Votre demande de devis ' . $reference,
                    '<p>Bonjour ' . $escapedName . ',</p><p>Votre demande a bien été enregistrée.</p>'
                        . '<p>Référence : <strong>' . $escapedReference . '</strong></p>'
                        . '<p><a href="' . htmlspecialchars($confirmationUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                        . '">Voir la confirmation</a></p>'
                        . '<p><a href="' . htmlspecialchars($verificationUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                        . '">Suivre votre demande de devis</a></p>',
                    "Bonjour {$customerName},\n\nVotre demande a bien été enregistrée.\nRéférence : {$reference}\n"
                        . ($confirmationUrl !== '' ? "\nConfirmation : {$confirmationUrl}" : '')
                        . "\nSuivi de votre demande : {$verificationUrl}",
                ));
            } catch (MailException) {
                $customerStatus = 'failed';
            }
        }
        if ($customerStatus !== 'sent') {
            $this->repository->addHistory(
                (int) $quote->getAttribute('id'),
                null,
                $customerStatus === 'failed' ? 'notification_failed' : 'notification_skipped',
                $customerStatus === 'failed'
                    ? 'L’e-mail de confirmation au client n’a pas pu être envoyé.'
                    : 'Le lien client n’a pas été envoyé : APP_URL n’est pas configurée.',
                null,
                ['recipient' => 'customer', 'status' => $customerStatus],
            );
        }

        $settings = $this->configuration->values();
        $adminRecipient = trim((string) ($settings['notification_email'] ?? ''));
        if ($adminRecipient === '') {
            $adminRecipient = trim((string) env('APP_ADMIN_EMAIL', ''));
        }
        if ($adminRecipient === '') {
            $adminStatus = 'not_configured';
        } elseif (filter_var($adminRecipient, FILTER_VALIDATE_EMAIL) === false) {
            $adminStatus = 'invalid_recipient';
        } else {
            $adminStatus = 'sent';
            try {
                $mail->send($mail->make(
                    $from,
                    $adminRecipient,
                    'Nouvelle demande de devis ' . $reference,
                    '<p>Une nouvelle demande de devis a été reçue.</p>'
                        . '<p>Référence : <strong>' . $escapedReference . '</strong></p>'
                        . '<p>Demandeur : ' . $escapedName . ' (' . htmlspecialchars(
                            $customerEmail,
                            ENT_QUOTES | ENT_SUBSTITUTE,
                            'UTF-8',
                        ) . ')</p>',
                    "Nouvelle demande de devis.\nRéférence : {$reference}\n"
                        . "Demandeur : {$customerName} ({$customerEmail})",
                ));
            } catch (MailException) {
                $adminStatus = 'failed';
                $this->repository->addHistory(
                    (int) $quote->getAttribute('id'),
                    null,
                    'notification_failed',
                    'L’e-mail de notification à l’administrateur n’a pas pu être envoyé.',
                    null,
                    ['recipient' => 'admin'],
                );
            }
        }

        if ($adminStatus === 'not_configured' || $adminStatus === 'invalid_recipient') {
            $this->repository->addHistory(
                (int) $quote->getAttribute('id'),
                null,
                'notification_skipped',
                'La notification administrateur n’a pas été envoyée : destinataire non configuré.',
                null,
                ['recipient' => 'admin', 'status' => $adminStatus],
            );
        }

        return ['customer' => $customerStatus, 'admin' => $adminStatus];
    }

    private function mailFromAddress(): string
    {
        $from = trim((string) env('MAIL_FROM_ADDRESS', ''));
        if ($from === '') {
            $fromKey = Mail::userName();
            $from = $fromKey === '' ? '' : trim((string) env($fromKey, ''));
        }
        return $from;
    }

    private function requireQuoteUser(string ...$permissions): User
    {
        $userId = $this->session->getUserId();
        $user = $userId === null ? null : User::find($userId);
        if ($user === null || !$user->is_active()) {
            throw new GateException();
        }
        if (!$user->isSuper() && !array_filter(
            $permissions,
            static fn(string $permission): bool => $user->hasPermission($permission)
        )) {
            throw new GateException();
        }
        return $user;
    }

    private function assertEnabled(): void
    {
        $this->serviceState->assertEnabled();
    }

    private function restoreCustomerAccessHash(QuoteRecord $quote, mixed $previousHash): void
    {
        if ($previousHash !== null && !is_string($previousHash)) {
            throw new RuntimeException('Le jeton d’accès client enregistré est invalide.');
        }
        if (!$quote->update(['customer_access_token_hash' => $previousHash])) {
            throw new RuntimeException('Impossible de restaurer l’accès client précédent.');
        }
    }

    private static function csvValue(mixed $value): string
    {
        $text = (string) ($value ?? '');
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $text = "'" . $text;
        }
        return '"' . str_replace('"', '""', $text) . '"';
    }
}
