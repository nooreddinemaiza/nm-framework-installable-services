<?php

declare(strict_types=1);

namespace NM\Services\Translation\Contracts;

interface TranslationSourceInterface
{
    public function get(string $key, string $locale): ?string;

    public function has(string $key, string $locale): bool;

    /**
     * @return array<string, string>
     */
    public function all(string $locale): array;
}
