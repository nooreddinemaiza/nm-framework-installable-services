<?php

declare(strict_types=1);

namespace NM\Services\Translation\Controllers;

use App\Models\User;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use NM\Services\Translation\Services\TranslationConfigurationStore;
use NM\Services\Translation\Services\TranslationServiceState;

final class TranslationConfigurationController
{
    public function __construct(
        private readonly SessionInterface $session,
        private readonly TranslationConfigurationStore $configuration,
        private readonly TranslationServiceState $serviceState,
    ) {
    }

    public function save(Request $request): Response
    {
        $this->requireSuperAdmin();
        $this->serviceState->assertEnabled();

        $token = $request->input('csrf_token');
        if (!is_string($token) || !$this->session->verifyCsrfToken($token)) {
            return new Response('Jeton CSRF invalide.', 403);
        }

        $defaultLocale = $request->input('default_locale');
        $fallbackLocale = $request->input('fallback_locale');
        if (!is_string($defaultLocale) || !is_string($fallbackLocale)) {
            return new Response('Sélectionnez une langue par défaut et une langue de repli.', 422);
        }

        try {
            $this->configuration->save($defaultLocale, $fallbackLocale);
            $this->session->addFlash('service_configuration', 'La configuration du service de traduction a été enregistrée.');
            $this->session->addFlash('service_configuration_variant', 'success');
        } catch (\InvalidArgumentException $exception) {
            $this->session->addFlash('service_configuration', $exception->getMessage());
            $this->session->addFlash('service_configuration_variant', 'danger');
        } catch (\RuntimeException) {
            $this->session->addFlash(
                'service_configuration',
                'La configuration n’a pas pu être enregistrée. Vérifiez le stockage des paramètres.',
            );
            $this->session->addFlash('service_configuration_variant', 'danger');
        }

        return Response::redirect('/dashboard/settings/services');
    }

    private function requireSuperAdmin(): User
    {
        $userId = $this->session->getUserId();
        $user = $userId === null ? null : User::find($userId);
        if (!$user instanceof User || !$user->is_active() || !$user->isSuper()) {
            throw new NotFoundHttpException();
        }

        return $user;
    }
}
