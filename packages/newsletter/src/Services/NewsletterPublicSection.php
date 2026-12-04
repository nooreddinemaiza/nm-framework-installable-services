<?php

declare(strict_types=1);

namespace NM\Services\Newsletter\Services;

use Core\Security\CsrfTokenManager;
use Core\Services\Registry\IndependentServiceManager;
use Core\View\ViewFactory;

final class NewsletterPublicSection
{
    public function __construct(
        private readonly IndependentServiceManager $services,
        private readonly NewsletterConfigurationStore $configuration,
        private readonly ViewFactory $views,
    ) {
    }

    public function render(string $page): string
    {
        if (!$this->services->isEnabled('newsletter')
            || !in_array($page, $this->configuration->values()['pages'], true)) {
            return '';
        }

        return $this->views->render('newsletter::public.signup', [
            'csrf_token' => (new CsrfTokenManager(app()->session()))->generateToken(),
        ]);
    }
}
