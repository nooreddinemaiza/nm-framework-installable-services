<?php

declare(strict_types=1);

namespace NM\Services\Newsletter\Services;

use Core\Services\IndependentServiceRegistry;

final class NewsletterState
{
    public function __construct(private readonly IndependentServiceRegistry $services)
    {
    }

    public function isEnabled(): bool
    {
        return $this->services->status('newsletter') === 'active';
    }
}
