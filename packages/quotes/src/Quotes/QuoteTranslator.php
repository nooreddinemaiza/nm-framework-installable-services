<?php

declare(strict_types=1);

namespace NM\Services\Quotes\Quotes;

use Core\Translation\TranslatorInterface;

final class QuoteTranslator implements TranslatorInterface
{
    public function __construct(
        private readonly TranslatorInterface $framework,
        private readonly TranslatorInterface $service,
    ) {
    }

    public function get(string $key, array $replace = [], ?string $locale = null): string
    {
        $locale ??= $this->getLocale();
        if ($this->service->has($key, $locale) || $this->service->has($key, 'fr-FR')) {
            return $this->service->get($key, $replace, $locale);
        }
        return $this->framework->get($key, $replace, $locale);
    }

    public function has(string $key, ?string $locale = null): bool
    {
        $locale ??= $this->getLocale();
        return $this->service->has($key, $locale)
            || $this->service->has($key, 'fr-FR')
            || $this->framework->has($key, $locale);
    }

    public function all(?string $locale = null): array
    {
        return array_merge($this->framework->all($locale), $this->service->all($locale));
    }

    public function setLocale(string $locale): void
    {
        $this->framework->setLocale($locale);
        $this->service->setLocale($locale);
    }

    public function getLocale(): string
    {
        return $this->framework->getLocale();
    }
}
