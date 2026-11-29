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
use Core\View\ViewFactory;
use App\Helpers\NavbarFactory;
use NM\Services\Quotes\Quotes\QuoteConfigurationStore;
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
        private readonly ?ViewFactory $factory = null,
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->requireQuoteUser('quotes.view', 'quotes.create');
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
        $items = $data['items'] ?? null;
        if (!is_array($items)) {
            return $this->jsonResponse(['success' => false, 'error' => 'Au moins une ligne est requise.'], 422);
        }

        try {
            $userId = $this->session->getUserId();
            $quote = $this->quotes->create($data, array_values($items), $userId);
            return $this->jsonResponse([
                'success' => true,
                'reference' => $quote->getAttribute('reference'),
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
            $results = $this->quotes->searchCatalog(
                is_string($term) ? $term : null,
                $category > 0 ? $category : null,
                $brand > 0 ? $brand : null,
                $limit
            );
            return $this->jsonResponse(['success' => true, 'data' => $results]);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonResponse(['success' => false, 'error' => $exception->getMessage()], 422);
        }
    }

    public function data(Request $request): Response
    {
        $user = $this->requireQuoteUser('quotes.view', 'quotes.create');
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
        $user = $this->requireQuoteUser('quotes.view', 'quotes.create', 'quotes.update');
        $this->assertEnabled();
        $id = $request->query->getInt('id');
        $quote = $id > 0 ? $this->repository->find($id) : null;
        if (!$quote instanceof QuoteRecord) {
            throw new NotFoundHttpException();
        }

        $attributes = $quote->toArray();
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

        $escapedMessage = nl2br(htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        $escapedName = htmlspecialchars(
            (string) $quote->getAttribute('customer_name'),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        $reference = (string) $quote->getAttribute('reference');
        $text = 'Bonjour ' . (string) $quote->getAttribute('customer_name')
            . ",\n\n{$message}\n\nRéférence de votre devis : {$reference}";
        $html = '<p>Bonjour ' . $escapedName . ',</p><p>' . $escapedMessage . '</p>'
            . '<p>Référence de votre devis : <strong>'
            . htmlspecialchars($reference, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</strong></p>';

        try {
            $mail->send($mail->make($from, $recipient, $subject, $html, $text));
        } catch (MailException $exception) {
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
            $updated = $this->quotes->transition($quote, $status, $userId);
            return $this->jsonResponse(['success' => true, 'data' => $updated->toArray()]);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonResponse(['success' => false, 'error' => $exception->getMessage()], 422);
        }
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
        $id = $request->query->getInt('id');
        $quote = $id > 0 ? $this->repository->find($id) : null;
        $quotes = $quote instanceof QuoteRecord
            ? [$quote]
            : QuoteRecord::query()->orderBy('created_at', 'DESC')->limit(5000)->get();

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

    private static function csvValue(mixed $value): string
    {
        $text = (string) ($value ?? '');
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $text = "'" . $text;
        }
        return '"' . str_replace('"', '""', $text) . '"';
    }
}
