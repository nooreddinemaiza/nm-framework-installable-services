<?php

declare(strict_types=1);

namespace NM\Services\Newsletter\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Mail\MailerInterface;
use Core\Services\Registry\IndependentServiceManager;
use Core\View\ViewFactory;
use App\Services\Mail;
use Core\Services\IndependentServiceRegistry;
use NM\Services\Newsletter\Services\NewsletterConfigurationStore;
use NM\Services\Newsletter\Services\NewsletterState;
use NM\Services\Newsletter\Services\SubscriptionService;
use NM\Services\Newsletter\Services\NewsletterIntegrationManager;

final class NewsletterServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->singleton(MailerInterface::class, fn(): MailerInterface =>
            new Mail($this->app()->viewFactory())
        );
        $this->singleton(NewsletterConfigurationStore::class, static fn(): NewsletterConfigurationStore =>
            new NewsletterConfigurationStore()
        );
        $this->singleton(NewsletterState::class, fn(): NewsletterState =>
            new NewsletterState($this->app()->get(IndependentServiceRegistry::class))
        );
        $this->singleton(NewsletterIntegrationManager::class, fn(): NewsletterIntegrationManager =>
            new NewsletterIntegrationManager($this->app()->get(IndependentServiceRegistry::class))
        );
        $this->singleton(NewsletterPublicSection::class, fn(): NewsletterPublicSection =>
            new NewsletterPublicSection(
                $this->app()->get(IndependentServiceManager::class),
                $this->app()->get(NewsletterConfigurationStore::class),
                $this->app()->viewFactory(),
            )
        );
        $this->singleton(SubscriptionService::class, fn(): SubscriptionService =>
            new SubscriptionService(
                $this->app()->get(NewsletterConfigurationStore::class),
                $this->app()->get(MailerInterface::class),
            )
        );
    }
}
