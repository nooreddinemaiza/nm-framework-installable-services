<?php

declare(strict_types=1);

namespace NM\Services\Quotes\Quotes;

use Core\Exceptions\Http\ServiceNotInstalledException;
use Core\Services\IndependentServiceRegistry;

final class QuoteServiceState
{
    public function __construct(private readonly IndependentServiceRegistry $services)
    {
    }

    public function assertEnabled(): void
    {
        if ($this->services->status('quotes') !== 'active') {
            throw new ServiceNotInstalledException('Le service requis [quotes] n’est pas actif.');
        }
    }
}
