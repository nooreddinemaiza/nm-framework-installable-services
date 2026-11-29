<?php

declare(strict_types=1);

namespace NM\Services\Translation\Providers;

use Core\Container\AbstractServiceProvider;
use Core\Http\SessionInterface;
use Core\Services\IndependentServiceRegistry;
use Core\Translation\LocaleManager;
use Core\Translation\Translator;
use Core\Translation\TranslatorInterface;
use InvalidArgumentException;
use NM\Services\Translation\Services\CompositeTranslator;
use NM\Services\Translation\Services\TranslationManager;
use NM\Services\Translation\Services\TranslationConfigurationStore;
use NM\Services\Translation\Services\TranslationServiceState;
use NM\Services\Translation\Services\TranslationSourceRegistry;
use NM\Services\Translation\Sources\FileTranslationSource;

final class TranslationServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->singleton(TranslationConfigurationStore::class, function (): TranslationConfigurationStore {
            $configuration = $this->baseTranslationConfiguration();

            return new TranslationConfigurationStore([
                'default_locale' => $configuration['default_locale'],
                'fallback_locale' => $configuration['fallback_locale'],
                'locales' => $configuration['locales'],
            ]);
        });
        $this->singleton(TranslationServiceState::class, function (): TranslationServiceState {
            return new TranslationServiceState($this->app()->get(IndependentServiceRegistry::class));
        });
        $this->singleton(TranslationSourceRegistry::class, function (): TranslationSourceRegistry {
            $services = $this->app()->get(IndependentServiceRegistry::class);
            $service = $services->get('translation');
            $resourcePath = $service?->componentPath('resources');
            if ($resourcePath === null || !is_dir($resourcePath . DIRECTORY_SEPARATOR . 'lang')) {
                throw new \RuntimeException('Les catalogues du service de traduction sont introuvables.');
            }

            $configuration = $this->translationConfiguration();
            $priorities = $configuration['source_priorities'] ?? [];
            $registry = new TranslationSourceRegistry();
            $registry->register(
                new FileTranslationSource(
                    $resourcePath . DIRECTORY_SEPARATOR . 'lang',
                    (string) $configuration['fallback_locale'],
                ),
                $this->sourcePriority($priorities, 'package', 200),
            );

            foreach ($services->all() as $id => $definition) {
                if ($id === 'translation' || ($definition->components['resources'] ?? false) !== true) {
                    continue;
                }
                $resources = $definition->componentPath('resources');
                $languageDirectory = $resources === null
                    ? null
                    : $resources . DIRECTORY_SEPARATOR . 'lang';
                if ($languageDirectory === null || !is_dir($languageDirectory)) {
                    continue;
                }

                $registry->register(
                    new FileTranslationSource(
                        $languageDirectory,
                        (string) $configuration['fallback_locale'],
                    ),
                    $this->sourcePriority($priorities, 'package', 200),
                    $id,
                );
            }

            return $registry;
        });
        $this->singleton(CompositeTranslator::class, function (): CompositeTranslator {
            $configuration = $this->translationConfiguration();
            $definition = $this->app()->get(IndependentServiceRegistry::class)->get('translation');
            if ($definition === null) {
                throw new \RuntimeException('Les ressources du service de traduction sont introuvables.');
            }
            $frameworkTranslator = $this->app()->get(Translator::class);
            if (!$frameworkTranslator instanceof TranslatorInterface) {
                throw new \RuntimeException('Le traducteur du framework est invalide.');
            }

            return new CompositeTranslator(
                $frameworkTranslator,
                null,
                $this->get(TranslationSourceRegistry::class),
                (string) $configuration['fallback_locale'],
            );
        });
        $this->singleton(TranslatorInterface::class, fn(): TranslatorInterface => $this->get(CompositeTranslator::class));
        $this->singleton(LocaleManager::class, function (): LocaleManager {
            $configuration = $this->translationConfiguration();
            $default = $this->app()->environment()->get(
                'APP_LOCALE',
                $configuration['default_locale'],
            );
            $supported = [];
            foreach ($configuration['locales'] as $locale => $definition) {
                if (($definition['active'] ?? false) === true) {
                    $supported[] = $locale;
                }
            }
            if (!is_string($default)
                || !in_array($default, $supported, true)
                || !in_array($configuration['fallback_locale'], $supported, true)) {
                throw new InvalidArgumentException('La locale par défaut doit être une langue active du service de traduction.');
            }

            return new LocaleManager(
                $this->app()->get(TranslatorInterface::class),
                $this->app()->get(SessionInterface::class),
                $default,
                $supported,
            );
        });
        $this->singleton(TranslationManager::class, function (): TranslationManager {
            $configuration = $this->translationConfiguration();
            $default = $this->app()->environment()->get(
                'APP_LOCALE',
                $configuration['default_locale'],
            );
            if (!is_string($default)) {
                throw new InvalidArgumentException('La locale par défaut doit être une chaîne.');
            }

            return new TranslationManager(
                $this->app()->get(TranslatorInterface::class),
                $this->app()->get(LocaleManager::class),
                $this->get(TranslationSourceRegistry::class),
                $default,
                $configuration['locales'],
            );
        });
    }

    public function boot(): void
    {
        $this->app()->viewFactory()->share('translation_service_enabled', true);
    }

    /**
     * @return array{
     *   default_locale: string,
     *   fallback_locale: string,
     *   locales: array<string, array{name?: string, native_name?: string, direction?: string, active?: bool}>,
     *   source_priorities?: array<string, int>
     * }
     */
    private function translationConfiguration(): array
    {
        $configuration = $this->baseTranslationConfiguration();
        $managedConfiguration = $this->get(TranslationConfigurationStore::class)->values();
        $configuration['default_locale'] = $managedConfiguration['default_locale'];
        $configuration['fallback_locale'] = $managedConfiguration['fallback_locale'];

        return $configuration;
    }

    /**
     * @return array{
     *   default_locale: string,
     *   fallback_locale: string,
     *   locales: array<string, array{name?: string, native_name?: string, direction?: string, active?: bool}>,
     *   source_priorities?: array<string, int>
     * }
     */
    private function baseTranslationConfiguration(): array
    {
        $configuration = $this->app()->config('services.translation', []);
        if (!is_array($configuration)) {
            throw new InvalidArgumentException('La configuration de traduction doit être un tableau.');
        }

        if (!isset($configuration['default_locale'])) {
            $legacyConfiguration = $this->app()->config('translation', []);
            $configuration['default_locale'] = is_array($legacyConfiguration)
                ? ($legacyConfiguration['default_locale'] ?? 'fr-FR')
                : 'fr-FR';
        }
        $configuration['fallback_locale'] ??= 'fr-FR';
        $configuration['locales'] ??= [
            'fr-FR' => ['active' => true],
            'ar-MA' => ['active' => true],
        ];

        if (!is_string($configuration['default_locale'])
            || !is_string($configuration['fallback_locale'])
            || !is_array($configuration['locales'])
            || $configuration['locales'] === []) {
            throw new InvalidArgumentException('La locale par défaut, le repli et les langues doivent être configurés.');
        }

        foreach ($configuration['locales'] as $locale => $definition) {
            if (!is_string($locale)
                || preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/i', $locale) !== 1
                || !is_array($definition)
                || (isset($definition['active']) && !is_bool($definition['active']))) {
                throw new InvalidArgumentException('La définition d’une langue de traduction est invalide.');
            }
        }

        return $configuration;
    }

    private function sourcePriority(array $priorities, string $source, int $default): int
    {
        $priority = $priorities[$source] ?? $default;
        if (!is_int($priority)) {
            throw new InvalidArgumentException("La priorité de la source [{$source}] doit être un entier.");
        }

        return $priority;
    }
}
