<?php

declare(strict_types=1);

namespace NM\Services\Translation\Sources;

use Core\Translation\Translator;
use NM\Services\Translation\Contracts\TranslationSourceInterface;

final class FileTranslationSource implements TranslationSourceInterface
{
    private readonly Translator $translator;

    public function __construct(
        string $languageDirectory,
        string $defaultLocale,
    ) {
        $this->translator = new Translator(
            $languageDirectory,
            $defaultLocale,
            $defaultLocale,
        );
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
