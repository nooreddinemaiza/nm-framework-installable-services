<?php

declare(strict_types=1);

namespace NM\Services\Newsletter\Controllers;

use App\Controllers\Controller;
use App\Models\User;
use Core\Http\Request;
use Core\Http\Response;
use Core\Services\IndependentServiceRegistry;
use Core\View\ViewFactory;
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
        $perPage = 20;
        $search = trim((string) ($input['search'] ?? ''));
        $status = trim((string) ($input['status'] ?? ''));

        $query = Subscriber::query();
        if ($status !== '') {
            $query->where('status', '=', $status);
        }
        if ($search !== '') {
            $query->where('email', 'LIKE', '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%');
        }
        $total = $query->count();
        $rows = $query->orderBy('created_at', 'desc')->paginate($page, $perPage)->items();
        $data = [];
        foreach ($rows as $subscriber) {
            $data[] = [
                'reference' => (string) $subscriber->getAttribute('email_hash'),
                'email' => (string) $subscriber->getAttribute('email'),
                'status' => $subscriber->getAttribute('status'),
                'confirmed_at' => $subscriber->getAttribute('confirmed_at'),
                'consent_at' => $subscriber->getAttribute('consent_at'),
                'created_at' => $subscriber->getAttribute('created_at'),
            ];
        }
        return $this->jsonResponse([
            'success' => true,
            'data' => $data,
            'pagination' => ['current_page' => $page, 'per_page' => $perPage, 'total' => $total],
        ]);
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
        $reference = strtolower(trim($id));
        $subscriber = preg_match('/^[a-f0-9]{64}$/', $reference) === 1
            ? Subscriber::query()->where('email_hash', '=', $reference)->first()
            : null;
        if (!$subscriber instanceof Subscriber) {
            return $this->jsonResponse(['success' => false, 'message' => 'Abonné introuvable.'], 404);
        }
        $subscriber->update([
            'status' => Subscriber::STATUS_DELETED,
            'unsubscribed_at' => gmdate('Y-m-d H:i:s'),
            'email' => '',
            'first_name' => null,
        ]);
        return $this->jsonResponse(['success' => true, 'message' => 'Abonné désactivé.']);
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

    private function requireAuthorized(): User
    {
        $user = app()->user();
        if (!$user instanceof User || !$user->is_active() || !$user->isSuper()) {
            throw new \Core\Exceptions\Http\NotFoundHttpException();
        }

        return $user;
    }
}
