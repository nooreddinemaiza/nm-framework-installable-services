<?php

declare(strict_types=1);

namespace NM\Services\Translation\Contracts;

interface ContentTranslationSourceInterface extends TranslationSourceInterface
{
    public function getContent(
        string $entity,
        int|string $id,
        string $field,
        string $locale,
    ): ?string;
}
