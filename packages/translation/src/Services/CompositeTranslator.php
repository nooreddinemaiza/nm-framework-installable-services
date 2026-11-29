<?php

declare(strict_types=1);

namespace NM\Services\Translation\Services;

use Core\Translation\TranslatorInterface;
use NM\Services\Translation\Sources\TranslatorSourceAdapter;

final class CompositeTranslator implements TranslatorInterface
{
    /** @var array<string, string|null> */
    private array $resolved = [];

    /** @var array<string, bool> */
    private array $existence = [];

    /** @var array<string, array<string, string>> */
    private array $catalogs = [];

    private readonly TranslationSourceRegistry $sources;

    public function __construct(
        private readonly TranslatorInterface $frameworkTranslator,
        ?TranslatorInterface $serviceTranslator = null,
        ?TranslationSourceRegistry $sources = null,
        private readonly string $fallbackLocale = 'fr-FR',
    ) {
        $this->sources = $sources ?? new TranslationSourceRegistry();
        if ($sources === null && $serviceTranslator !== null) {
            $this->sources->register(
                new TranslatorSourceAdapter($serviceTranslator),
                200,
            );
        } elseif ($sources === null) {
            throw new \InvalidArgumentException('Une source de traduction est requise.');
        }
    }

    public function get(string $key, array $replace = [], ?string $locale = null): string
    {
        $locale ??= $this->getLocale();
        $cacheKey = $locale . "\0" . $key;
        if (!array_key_exists($cacheKey, $this->resolved)) {
            $this->resolved[$cacheKey] = $this->resolve($key, $locale)
                ?? ($locale === $this->fallbackLocale ? null : $this->resolve($key, $this->fallbackLocale));
        }

        $line = $this->resolved[$cacheKey];
        if ($line === null) {
            $line = $this->frameworkTranslator->get($key, [], $locale);
        }

        return $this->applyReplacements($line, $replace);
    }

    public function has(string $key, ?string $locale = null): bool
    {
        $locale ??= $this->getLocale();
        $cacheKey = $locale . "\0" . $key;
        if (!array_key_exists($cacheKey, $this->existence)) {
            $this->existence[$cacheKey] = $this->resolve($key, $locale) !== null
                || ($locale !== $this->fallbackLocale && $this->resolve($key, $this->fallbackLocale) !== null)
                || $this->frameworkTranslator->has($key, $locale)
                || ($locale !== $this->fallbackLocale && $this->frameworkTranslator->has($key, $this->fallbackLocale));
        }

        return $this->existence[$cacheKey];
    }

    public function all(?string $locale = null): array
    {
        $locale ??= $this->getLocale();
        if (!isset($this->catalogs[$locale])) {
            $this->catalogs[$locale] = array_replace(
                $this->frameworkTranslator->all($locale),
                $this->sources->all($locale),
            );
        }

        return $this->catalogs[$locale];
    }

    public function setLocale(string $locale): void
    {
        $this->frameworkTranslator->setLocale($locale);
    }

    public function getLocale(): string
    {
        return $this->frameworkTranslator->getLocale();
    }

    public function clearCache(?string $locale = null, ?string $namespace = null): void
    {
        if ($locale === null && $namespace === null) {
            $this->resolved = [];
            $this->existence = [];
            $this->catalogs = [];
            return;
        }

        foreach (array_keys($this->resolved) as $key) {
            [$cachedLocale, $cachedKey] = explode("\0", $key, 2);
            if (($locale === null || $cachedLocale === $locale)
                && ($namespace === null || str_starts_with($cachedKey, $namespace . '::'))) {
                unset($this->resolved[$key]);
            }
        }
        foreach (array_keys($this->existence) as $key) {
            [$cachedLocale, $cachedKey] = explode("\0", $key, 2);
            if (($locale === null || $cachedLocale === $locale)
                && ($namespace === null || str_starts_with($cachedKey, $namespace . '::'))) {
                unset($this->existence[$key]);
            }
        }

        if ($locale !== null) {
            unset($this->catalogs[$locale]);
        } elseif ($namespace !== null) {
            $this->catalogs = [];
        }
    }

    private function resolve(string $key, string $locale): ?string
    {
        if (str_contains($key, '::')) {
            [$namespace, $nestedKey] = explode('::', $key, 2);
            if ($nestedKey === '') {
                return null;
            }
            $source = $this->sources->sourceForNamespace($namespace);
            return $source?->get($nestedKey, $locale);
        }

        foreach ($this->sources->publicSources() as $source) {
            $value = $source->get($key, $locale);
            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param array<string, string|int|float> $replace
     */
    private function applyReplacements(string $line, array $replace): string
    {
        if ($replace === []) {
            return $line;
        }

        $search = array_map(static fn(string $key): string => ':' . $key, array_keys($replace));
        $values = array_map(static fn(string|int|float $value): string => (string) $value, array_values($replace));

        return str_replace($search, $values, $line);
    }
}
