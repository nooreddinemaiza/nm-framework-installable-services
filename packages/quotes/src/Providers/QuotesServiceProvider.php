<?php

declare(strict_types=1);

namespace NM\Services\Quotes\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Database\ConnectionManager;
use Core\Services\IndependentServiceRegistry;
use Core\Filesystem\FileInterface;
use Core\Translation\Translator;
use Core\Translation\TranslatorInterface;
use NM\Services\Quotes\Quotes\QuoteAttachmentService;
use NM\Services\Quotes\Quotes\QuoteConfigurationStore;
use NM\Services\Quotes\Quotes\QuoteCatalogService;
use NM\Services\Quotes\Quotes\QuoteCustomerAccess;
use NM\Services\Quotes\Quotes\QuotePdfService;
use NM\Services\Quotes\Quotes\QuoteRepository;
use NM\Services\Quotes\Quotes\QuoteResponseService;
use NM\Services\Quotes\Quotes\QuoteTranslator;
use RuntimeException;
use NM\Services\Quotes\Quotes\QuoteService;
use NM\Services\Quotes\Quotes\QuoteServiceState;

final class QuotesServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->singleton(QuoteServiceState::class, function (): QuoteServiceState {
            return new QuoteServiceState($this->app()->get(IndependentServiceRegistry::class));
        });
        $this->singleton(QuoteTranslator::class, function (): QuoteTranslator {
            $definition = $this->app()->get(IndependentServiceRegistry::class)->get('quotes');
            $resources = $definition?->componentPath('resources');
            if ($resources === null) {
                throw new RuntimeException('Les ressources de traduction du service Devis sont introuvables.');
            }
            $framework = $this->app()->get(TranslatorInterface::class);
            return new QuoteTranslator(
                $framework,
                new Translator($resources . DIRECTORY_SEPARATOR . 'lang', $framework->getLocale(), 'fr-FR'),
            );
        });
        $this->singleton(QuoteConfigurationStore::class, function (): QuoteConfigurationStore {
            return new QuoteConfigurationStore(
                $this->app()->get(ConnectionManager::class)->connection()
            );
        });
        $this->singleton(QuoteRepository::class, static fn(): QuoteRepository => new QuoteRepository());
        $this->singleton(QuoteCustomerAccess::class, static fn(): QuoteCustomerAccess => new QuoteCustomerAccess());
        $this->singleton(QuoteCatalogService::class, function (): QuoteCatalogService {
            return new QuoteCatalogService($this->app()->get(ConnectionManager::class)->connection());
        });
        $this->singleton(QuoteAttachmentService::class, function (): QuoteAttachmentService {
            return new QuoteAttachmentService($this->app()->get(FileInterface::class));
        });
        $this->singleton(QuoteResponseService::class, function (): QuoteResponseService {
            return new QuoteResponseService(
                $this->app()->get(ConnectionManager::class)->connection(),
                $this->app()->get(QuoteRepository::class),
                $this->app()->get(QuoteConfigurationStore::class),
            );
        });
        $this->singleton(QuoteService::class, function (): QuoteService {
            return new QuoteService(
                $this->app()->get(QuoteRepository::class),
                $this->app()->get(QuoteConfigurationStore::class),
                $this->app()->get(ConnectionManager::class)->connection(),
            );
        });
        $this->singleton(QuotePdfService::class, function (): QuotePdfService {
            return new QuotePdfService($this->app()->get(QuoteRepository::class));
        });
    }
}
