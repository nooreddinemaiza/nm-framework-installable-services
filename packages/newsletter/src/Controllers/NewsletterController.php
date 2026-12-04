<?php

declare(strict_types=1);

namespace NM\Services\Newsletter\Controllers;

use App\Controllers\Controller;
use App\Models\User;
use Core\Http\Request;
use Core\Http\Response;
use Core\Services\IndependentServiceRegistry;
use Core\View\ViewFactory;
use DateTimeImmutable;
use DateTimeZone;
use NM\Services\Newsletter\Models\Category;
use NM\Services\Newsletter\Models\Event;
use NM\Services\Newsletter\Models\Token;
use NM\Services\Newsletter\Models\Subscriber;
use NM\Services\Newsletter\Models\Send;
use NM\Services\Newsletter\Services\NewsletterConfigurationStore;
use NM\Services\Newsletter\Services\NewsletterIntegrationManager;
use NM\Services\Newsletter\Services\NewsletterState;
use NM\Services\Newsletter\Services\SubscriptionService;

final class NewsletterController extends Controller
{
    public function __construct(
        private readonly NewsletterState $state,
        private readonly SubscriptionService $subscriptions,
        private readonly NewsletterConfigurationStore $configuration,
        private readonly NewsletterIntegrationManager $integration,
        private readonly IndependentServiceRegistry $registry,
        private readonly ViewFactory $views,
    ) {
    }

    public function publicPage(Request $request): Response
    {
        if (!$this->state->isEnabled()) {
            throw new \Core\Exceptions\Http\NotFoundHttpException();
        }
        return Response::view($this->views->render('public.confirm', [
            'mode' => $request->query('mode', 'confirm'),
        ]));
    }

    public function subscribe(Request $request): Response
    {
        if (!$this->state->isEnabled()) {
            return $this->jsonResponse(['success' => false, 'message' => 'Service indisponible.'], 503);
        }
        $ip = (string) ($request->server->get('REMOTE_ADDR') ?? '0.0.0.0');
        $result = $this->subscriptions->subscribe($request->json() ?? $request->all(), $ip);
        $status = (int) ($result['_http_status'] ?? ($result['success'] ? 200 : 422));
        unset($result['_http_status']);
        return $this->jsonResponse($result, $status);
    }

    public function confirm(Request $request): Response
    {
        if (!$this->state->isEnabled()) {
            return $this->jsonResponse(['success' => false, 'message' => 'Lien invalide ou expiré.'], 422);
        }
        $input = $request->json() ?? $request->all();
        $token = (string) ($input['token'] ?? '');
        $success = strlen($token) >= 32 && $this->subscriptions->confirm($token);
        return $this->jsonResponse([
            'success' => $success,
            'message' => $success ? 'Votre inscription est confirmée.' : 'Lien invalide ou expiré.',
        ], $success ? 200 : 422);
    }

    public function unsubscribe(Request $request): Response
    {
        if (!$this->state->isEnabled()) {
            return $this->jsonResponse(['success' => false, 'message' => 'Lien invalide ou expiré.'], 422);
        }
        $input = $request->json() ?? $request->all();
        $token = (string) ($input['token'] ?? '');
        $success = strlen($token) >= 32 && $this->subscriptions->unsubscribe($token);
        return $this->jsonResponse([
            'success' => $success,
            'message' => $success ? 'Votre désinscription est enregistrée.' : 'Lien invalide ou expiré.',
        ], $success ? 200 : 422);
    }

    public function dashboard(Request $request): Response
    {
        $user = $this->requireAuthorized();
        return new Response($this->views->renderWithLayout('app', 'dashboard', [
            'title' => 'Newsletter',
            'subscribers_count' => Subscriber::query()->count(),
            'csrf_token' => (new \Core\Security\CsrfTokenManager(app()->session()))->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $user->effectivePermissions('string'),
            'content_name' => 'dashboard.index',
            'activeNavTab' => 'newsletter',
            'showHome' => true,
            'breadcrumbs' => [
                ['label' => 'Newsletter'],
            ],
        ]));
    }

    public function data(Request $request): Response
    {
        $this->requireAuthorized();
        $input = $request->all();
        $page = max(1, (int) ($input['page'] ?? 1));
        $perPage = min(100, max(10, (int) ($input['per_page'] ?? 25)));
        $search = trim((string) ($input['search'] ?? ''));
        $status = trim((string) ($input['status'] ?? ''));
        $categoryId = trim((string) ($input['category_id'] ?? ''));
        $sort = (string) ($input['sort'] ?? 'date');
        $direction = strtolower((string) ($input['direction'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
        $sortColumns = [
            'id' => 'id',
            'name' => 'first_name',
            'date' => 'created_at',
            'created_at' => 'created_at',
        ];

        $query = Subscriber::query();
        if (in_array($status, [
            Subscriber::STATUS_ACTIVE,
            Subscriber::STATUS_PENDING,
            Subscriber::STATUS_UNSUBSCRIBED,
            Subscriber::STATUS_DELETED,
        ], true)) {
            $query->where('status', '=', $status);
        }
        if ($categoryId !== '' && ctype_digit($categoryId)) {
            $query->where('category_id', '=', (int) $categoryId);
        } elseif ($categoryId === 'none') {
            $query->whereNull('category_id');
        }
        if ($search !== '') {
            $term = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
            $query->where(static function ($builder) use ($term): void {
                $builder->where('email', 'LIKE', $term)
                    ->orWhere('first_name', 'LIKE', $term);
            });
        }
        $total = $query->count();
        $sortColumn = $sortColumns[$sort] ?? $sortColumns['date'];
        $rows = $query->orderBy($sortColumn, $direction)
            ->orderBy('id', $direction)
            ->paginate($page, $perPage)
            ->items();
        $categoryNames = [];
        foreach (Category::query()->get() as $category) {
            $categoryNames[(int) $category->getKey()] = (string) $category->getAttribute('name');
        }
        $data = [];
        foreach ($rows as $subscriber) {
            $data[] = [
                'id' => (int) $subscriber->getKey(),
                'email' => (string) $subscriber->getAttribute('email'),
                'name' => (string) ($subscriber->getAttribute('first_name') ?? ''),
                'status' => $subscriber->getAttribute('status'),
                'category_id' => $subscriber->getAttribute('category_id') !== null
                    ? (int) $subscriber->getAttribute('category_id')
                    : null,
                'category' => $categoryNames[(int) $subscriber->getAttribute('category_id')] ?? 'Sans catégorie',
                'activated_at' => $subscriber->getAttribute('activated_at')
                    ?? $subscriber->getAttribute('confirmed_at'),
                'consent_at' => $subscriber->getAttribute('consent_at'),
                'created_at' => $subscriber->getAttribute('created_at'),
            ];
        }
        return $this->jsonResponse([
            'success' => true,
            'data' => [
                'items' => $data,
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
            ],
        ]);
    }

    public function categories(): Response
    {
        $this->requireAuthorized();
        $data = array_map(static fn(Category $category): array => [
            'id' => (int) $category->getKey(),
            'name' => (string) $category->getAttribute('name'),
        ], Category::query()->orderBy('name')->get());

        return $this->jsonResponse(['success' => true, 'data' => $data]);
    }

    public function createSubscriber(Request $request): Response
    {
        $this->requireAuthorized();
        $input = $request->json() ?? $request->all();
        $emailInput = $input['email'] ?? null;
        $firstNameInput = $input['first_name'] ?? '';
        $email = is_string($emailInput) ? trim($emailInput) : '';
        $firstName = is_string($firstNameInput) ? trim($firstNameInput) : '';
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
            return $this->jsonResponse(['success' => false, 'message' => 'Adresse e-mail invalide.'], 422);
        }
        $consent = $input['consent'] ?? false;
        $hasConsent = is_bool($consent) || is_scalar($consent)
            ? filter_var($consent, FILTER_VALIDATE_BOOLEAN) === true
            : false;
        if (!is_string($firstNameInput) || strlen($firstName) > 80 || !$hasConsent) {
            return $this->jsonResponse([
                'success' => false,
                'message' => !is_string($firstNameInput) || strlen($firstName) > 80
                    ? 'Le prénom ne peut pas dépasser 80 caractères.'
                    : 'Le consentement de l’abonné est obligatoire.',
            ], 422);
        }
        $firstName = trim(preg_replace('/[\p{C}\p{Z}]+/u', ' ', $firstName) ?? '');
        $emailHash = hash('sha256', strtolower($email));
        $subscriber = Subscriber::query()->where('email_hash', '=', $emailHash)->first();
        $now = gmdate('Y-m-d H:i:s');
        $ip = (string) ($request->server->get('REMOTE_ADDR') ?? '0.0.0.0');
        if ($subscriber instanceof Subscriber) {
            if ($subscriber->getAttribute('status') === Subscriber::STATUS_ACTIVE) {
                return $this->jsonResponse(['success' => false, 'message' => 'Cette adresse est déjà abonnée.'], 409);
            }
            $subscriber->update([
                'email' => $email,
                'first_name' => $firstName !== '' ? $firstName : null,
                'status' => Subscriber::STATUS_ACTIVE,
                'consent_at' => $now,
                'consent_ip_hash' => hash('sha256', $ip),
                'activated_at' => $now,
                'unsubscribed_at' => null,
            ]);
            $eventType = 'admin_resubscribe';
        } else {
            $subscriber = Subscriber::create([
                'email_hash' => $emailHash,
                'email' => $email,
                'first_name' => $firstName !== '' ? $firstName : null,
                'status' => Subscriber::STATUS_ACTIVE,
                'consent_at' => $now,
                'consent_ip_hash' => hash('sha256', $ip),
                'activated_at' => $now,
            ]);
            $eventType = 'admin_subscribe';
        }
        Event::create([
            'subscriber_id' => $subscriber->getKey(),
            'email_hash' => $emailHash,
            'event_type' => $eventType,
            'created_at' => $now,
        ]);

        return $this->jsonResponse([
            'success' => true,
            'message' => 'Abonné ajouté.',
        ]);
    }

    public function sendNewsletterMessage(Request $request): Response
    {
        $this->requireAuthorized();
        $input = $request->json() ?? $request->all();
        $subjectInput = $input['subject'] ?? null;
        $bodyInput = $input['body'] ?? null;
        $subject = is_string($subjectInput) ? trim($subjectInput) : '';
        $body = is_string($bodyInput) ? $bodyInput : '';
        if (strlen($subject) < 3 || strlen($subject) > 190
            || preg_match('/[\r\n\x00-\x1F\x7F]/', $subject) === 1) {
            return $this->jsonResponse([
                'success' => false,
                'message' => 'L’objet doit contenir entre 3 et 190 caractères et ne pas contenir de retour à la ligne.',
            ], 422);
        }
        if (strlen($body) > 200000) {
            return $this->jsonResponse(['success' => false, 'message' => 'Le contenu dépasse la taille maximale autorisée.'], 422);
        }
        try {
            $body = \App\Services\RichTextSanitizer::sanitize($body);
        } catch (\InvalidArgumentException $error) {
            return $this->jsonResponse(['success' => false, 'message' => $error->getMessage()], 422);
        }
        if (!\App\Services\RichTextSanitizer::hasContent($body)) {
            return $this->jsonResponse(['success' => false, 'message' => 'Le contenu du message est obligatoire.'], 422);
        }

        $targetInput = $input['target'] ?? '';
        $target = is_string($targetInput) ? $targetInput : '';
        if ($target === 'selected') {
            $rawIds = $input['ids'] ?? null;
            if (!is_array($rawIds) || $rawIds === [] || count($rawIds) > 100) {
                return $this->jsonResponse(['success' => false, 'message' => 'Sélectionnez de 1 à 100 abonnés.'], 422);
            }
            $ids = [];
            foreach ($rawIds as $rawId) {
                if (!is_int($rawId) && !is_string($rawId)) {
                    return $this->jsonResponse(['success' => false, 'message' => 'La sélection contient un identifiant invalide.'], 422);
                }
                $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false) {
                    return $this->jsonResponse(['success' => false, 'message' => 'La sélection contient un identifiant invalide.'], 422);
                }
                $ids[] = $id;
            }
            $subscribers = Subscriber::query()
                ->where('status', '=', Subscriber::STATUS_ACTIVE)
                ->whereIn('id', array_values(array_unique($ids)))
                ->orderBy('id')
                ->limit(101)
                ->get();
        } elseif ($target === 'period') {
            $dateFrom = $input['date_from'] ?? '';
            $dateTo = $input['date_to'] ?? '';
            $range = is_string($dateFrom) && is_string($dateTo)
                ? $this->dateRange($dateFrom, $dateTo)
                : null;
            if ($range === null) {
                return $this->jsonResponse([
                    'success' => false,
                    'message' => 'La période est invalide : choisissez des dates passées sur 1 à 366 jours.',
                ], 422);
            }
            [$from, $to] = $range;
            $subscribers = Subscriber::query()
                ->where('status', '=', Subscriber::STATUS_ACTIVE)
                ->whereBetween('created_at', [$from->format('Y-m-d 00:00:00'), $to->format('Y-m-d 23:59:59')])
                ->orderBy('created_at')
                ->limit(101)
                ->get();
        } else {
            return $this->jsonResponse(['success' => false, 'message' => 'Audience invalide.'], 422);
        }

        if (count($subscribers) > 100) {
            return $this->jsonResponse([
                'success' => false,
                'message' => 'Cette audience dépasse 100 abonnés. Réduisez la période ou envoyez à une sélection.',
            ], 422);
        }
        if ($subscribers === []) {
            return $this->jsonResponse(['success' => false, 'message' => 'Aucun abonné actif ne correspond à cette audience.'], 422);
        }

        $sent = 0;
        $failed = 0;
        foreach ($subscribers as $subscriber) {
            if ($subscriber instanceof Subscriber
                && $this->subscriptions->sendCampaignMessage($subscriber, $subject, $body)) {
                $sent++;
            } else {
                $failed++;
            }
        }
        if ($sent === 0) {
            return $this->jsonResponse([
                'success' => false,
                'message' => 'Aucun message n’a été envoyé. Consultez le journal de l’application pour le détail.',
            ], 503);
        }

        return $this->jsonResponse([
            'success' => true,
            'message' => $failed === 0
                ? "{$sent} message(s) envoyé(s)."
                : "{$sent} message(s) envoyé(s), {$failed} échec(s). Consultez le journal de l’application.",
            'data' => ['sent' => $sent, 'failed' => $failed],
        ], $failed === 0 ? 200 : 207);
    }

    public function statistics(Request $request): Response
    {
        $this->requireAuthorized();
        $input = $request->all();
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $toInput = $input['date_to'] ?? $today->format('Y-m-d');
        $fromInput = $input['date_from'] ?? $today->modify('-29 days')->format('Y-m-d');
        $range = is_string($fromInput) && is_string($toInput)
            ? $this->dateRange($fromInput, $toInput)
            : null;
        if ($range === null) {
            return $this->jsonResponse([
                'success' => false,
                'message' => 'La période est invalide : choisissez des dates passées sur 1 à 366 jours.',
            ], 422);
        }
        [$from, $to] = $range;
        $events = Event::query()
            ->select('event_type')
            ->selectRaw('DATE(created_at) AS event_date, COUNT(*) AS event_total')
            ->whereBetween('created_at', [$from->format('Y-m-d 00:00:00'), $to->format('Y-m-d 23:59:59')])
            ->whereIn('event_type', ['subscribe', 'resubscribed', 'admin_subscribe', 'admin_resubscribe', 'unsubscribed'])
            ->groupBy('event_date', 'event_type')
            ->orderBy('event_date')
            ->get();

        $daily = [];
        for ($date = $from; $date <= $to; $date = $date->modify('+1 day')) {
            $daily[$date->format('Y-m-d')] = ['date' => $date->format('Y-m-d'), 'new' => 0, 'unsubscribed' => 0];
        }
        foreach ($events as $event) {
            $date = (string) $event->getAttribute('event_date');
            $type = (string) $event->getAttribute('event_type');
            if (!isset($daily[$date])) {
                continue;
            }
            if ($type === 'unsubscribed') {
                $daily[$date]['unsubscribed'] += (int) $event->getAttribute('event_total');
            } else {
                $daily[$date]['new'] += (int) $event->getAttribute('event_total');
            }
        }
        $newCount = array_sum(array_column($daily, 'new'));
        $unsubscribedCount = array_sum(array_column($daily, 'unsubscribed'));

        return $this->jsonResponse([
            'success' => true,
            'data' => [
                'period' => ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')],
                'summary' => [
                    'active' => Subscriber::query()->where('status', '=', Subscriber::STATUS_ACTIVE)->count(),
                    'unsubscribed' => Subscriber::query()->where('status', '=', Subscriber::STATUS_UNSUBSCRIBED)->count(),
                    'new_in_period' => $newCount,
                    'unsubscribed_in_period' => $unsubscribedCount,
                ],
                'daily' => array_values($daily),
            ],
        ]);
    }

    public function saveCategory(Request $request): Response
    {
        $this->requireAuthorized();
        $input = $request->json() ?? $request->all();
        $rawId = $input['id'] ?? null;
        $id = $rawId === null || $rawId === ''
            ? null
            : filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $name = trim((string) ($input['name'] ?? ''));
        if ($rawId !== null && $rawId !== '' && $id === false) {
            return $this->jsonResponse(['success' => false, 'message' => 'Identifiant de catégorie invalide.'], 422);
        }
        if (strlen($name) < 2 || strlen($name) > 60) {
            return $this->jsonResponse([
                'success' => false,
                'message' => 'Le nom de catégorie doit contenir entre 2 et 60 caractères.',
            ], 422);
        }

        $duplicateQuery = Category::query()->where('name', '=', $name);
        if ($id !== null) {
            $duplicateQuery->where('id', '!=', $id);
        }
        if ($duplicateQuery->first() instanceof Category) {
            return $this->jsonResponse(['success' => false, 'message' => 'Cette catégorie existe déjà.'], 409);
        }

        if ($id !== null) {
            $category = Category::find($id);
            if (!$category instanceof Category) {
                return $this->jsonResponse(['success' => false, 'message' => 'Catégorie introuvable.'], 404);
            }
            $category->update(['name' => $name]);
        } else {
            $category = Category::create(['name' => $name]);
        }

        return $this->jsonResponse([
            'success' => true,
            'message' => 'Catégorie enregistrée.',
            'data' => ['id' => (int) $category->getKey(), 'name' => $name],
        ]);
    }

    public function deleteCategory(string $id): Response
    {
        $this->requireAuthorized();
        $category = ctype_digit($id) ? Category::find((int) $id) : null;
        if (!$category instanceof Category) {
            return $this->jsonResponse(['success' => false, 'message' => 'Catégorie introuvable.'], 404);
        }

        Subscriber::query()->where('category_id', '=', $category->getKey())->update(['category_id' => null]);
        $category->delete();

        return $this->jsonResponse(['success' => true, 'message' => 'Catégorie supprimée.']);
    }

    public function configuration(Request $request): Response
    {
        $this->requireAuthorized();
        $this->configuration->save($request->json() ?? $request->all());
        $this->integration->integrateMissingTargets();
        return $this->jsonResponse(['success' => true, 'message' => 'Configuration enregistrée.']);
    }

    public function configurationData(): Response
    {
        $this->requireAuthorized();
        $articles = $this->registry->get('articles');
        $catalog = $this->registry->get('inventory-service');
        return $this->jsonResponse([
            'success' => true,
            'data' => [
                'values' => $this->configuration->values(),
                'pages' => [
                    'home' => ['label' => 'Accueil', 'available' => true],
                    'articles' => ['label' => 'Articles', 'available' => $articles !== null && $this->registry->status('articles') === 'active'],
                    'catalog' => ['label' => 'Produits / services', 'available' => $catalog !== null && $this->registry->status('inventory-service') === 'active'],
                ],
            ],
        ]);
    }

    public function deactivateSubscriber(Request $request, string $id): Response
    {
        $this->requireAuthorized();
        $subscriber = ctype_digit($id) ? Subscriber::find((int) $id) : null;
        if (!$subscriber instanceof Subscriber) {
            return $this->jsonResponse(['success' => false, 'message' => 'Abonné introuvable.'], 404);
        }
        $subscriber->update([
            'status' => Subscriber::STATUS_UNSUBSCRIBED,
            'unsubscribed_at' => gmdate('Y-m-d H:i:s'),
        ]);
        return $this->jsonResponse(['success' => true, 'message' => 'Abonné désactivé.']);
    }

    public function deleteSubscriber(string $id): Response
    {
        $this->requireAuthorized();
        $subscriber = ctype_digit($id) ? Subscriber::find((int) $id) : null;
        if (!$subscriber instanceof Subscriber) {
            return $this->jsonResponse(['success' => false, 'message' => 'Abonné introuvable.'], 404);
        }

        $subscriberId = $subscriber->getKey();
        Token::query()->where('subscriber_id', '=', $subscriberId)->delete();
        Event::query()->where('subscriber_id', '=', $subscriberId)->delete();
        $subscriber->delete();

        return $this->jsonResponse(['success' => true, 'message' => 'Abonné supprimé définitivement.']);
    }

    public function bulkAction(Request $request): Response
    {
        $this->requireAuthorized();
        $input = $request->json() ?? $request->all();
        $action = (string) ($input['action'] ?? '');
        $ids = $input['ids'] ?? null;
        if (!in_array($action, ['delete', 'deactivate', 'categorize'], true)
            || !is_array($ids)
            || $ids === []
            || count($ids) > 100) {
            return $this->jsonResponse(['success' => false, 'message' => 'Action ou sélection invalide.'], 422);
        }

        $subscriberIds = [];
        foreach ($ids as $id) {
            $validated = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($validated === false) {
                return $this->jsonResponse(['success' => false, 'message' => 'La sélection contient un identifiant invalide.'], 422);
            }
            $subscriberIds[] = $validated;
        }
        $subscriberIds = array_values(array_unique($subscriberIds));
        $categoryId = null;
        if ($action === 'categorize') {
            $categoryId = filter_var($input['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($categoryId === false || !(Category::find($categoryId) instanceof Category)) {
                return $this->jsonResponse(['success' => false, 'message' => 'Choisissez une catégorie valide.'], 422);
            }
        }

        $completed = 0;
        $failed = 0;
        foreach ($subscriberIds as $subscriberId) {
            $subscriber = Subscriber::find($subscriberId);
            if (!$subscriber instanceof Subscriber) {
                $failed++;
                continue;
            }
            if ($action === 'categorize') {
                $subscriber->update(['category_id' => $categoryId]);
                $completed++;
            } elseif ($action === 'deactivate') {
                $subscriber->update([
                    'status' => Subscriber::STATUS_UNSUBSCRIBED,
                    'unsubscribed_at' => gmdate('Y-m-d H:i:s'),
                ]);
                $completed++;
            } elseif ($action === 'delete') {
                Token::query()->where('subscriber_id', '=', $subscriberId)->delete();
                Event::query()->where('subscriber_id', '=', $subscriberId)->delete();
                $subscriber->delete();
                $completed++;
            }
        }

        $verb = match ($action) {
            'delete' => 'abonné(s) supprimé(s)',
            'deactivate' => 'abonné(s) désactivé(s)',
            'categorize' => 'abonné(s) classé(s)',
        };
        $message = $completed . ' ' . $verb . ($failed > 0 ? ', ' . $failed . ' échec(s).' : '.');
        return $this->jsonResponse([
            'success' => true,
            'message' => $message,
            'completed' => $completed,
            'failed' => $failed,
        ]);
    }

    public function createSend(Request $request): Response
    {
        $this->requireAuthorized();
        $input = $request->json() ?? $request->all();
        $subject = trim((string) ($input['subject'] ?? ''));
        $body = trim((string) ($input['body'] ?? ''));
        if (strlen($subject) < 3 || strlen($subject) > 190 || strlen($body) < 1 || strlen($body) > 50000) {
            return $this->jsonResponse(['success' => false, 'message' => 'Contenu invalide.'], 422);
        }
        Send::create([
            'subject' => htmlspecialchars($subject, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'body' => htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'status' => 'draft',
        ]);
        return $this->jsonResponse(['success' => true, 'message' => 'Envoi préparé.']);
    }

    private function dateRange(string $from, string $to): ?array
    {
        $timezone = new DateTimeZone('UTC');
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $from, $timezone);
        $startErrors = DateTimeImmutable::getLastErrors();
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', $to, $timezone);
        $endErrors = DateTimeImmutable::getLastErrors();
        $invalidStart = $start === false || ($startErrors !== false
            && ($startErrors['warning_count'] > 0 || $startErrors['error_count'] > 0));
        $invalidEnd = $end === false || ($endErrors !== false
            && ($endErrors['warning_count'] > 0 || $endErrors['error_count'] > 0));
        if ($invalidStart || $invalidEnd || $start === false || $end === false) {
            return null;
        }

        $today = new DateTimeImmutable('today', $timezone);
        if ($start > $end || $end > $today || $start->diff($end)->days > 365) {
            return null;
        }

        return [$start, $end];
    }

    private function requireAuthorized(): User
    {
        $user = app()->user();
        if (!$user instanceof User || !$user->is_active() || !$user->isSuper()) {
            throw new \Core\Exceptions\Http\NotFoundHttpException();
        }

        return $user;
    }
}
