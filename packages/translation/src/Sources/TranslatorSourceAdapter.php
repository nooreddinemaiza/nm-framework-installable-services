<?php

declare(strict_types=1);

namespace NM\Services\Translation\Sources;

use Core\Translation\TranslatorInterface;
use NM\Services\Translation\Contracts\TranslationSourceInterface;

final class TranslatorSourceAdapter implements TranslationSourceInterface
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function get(string $key, string $locale): ?string
    {
        return $this->translator->has($key, $locale)
            ? $this->translator->get($key, [], $locale)
            : null;
    }

    public function has(string $key, string $locale): bool
    {
        return $this->translator->has($key, $locale);
    }

    public function all(string $locale): array
    {
        return $this->translator->all($locale);
    }
}
