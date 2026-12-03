<?php

declare(strict_types=1);

namespace NM\Services\Newsletter\Services;

use Core\Services\IndependentServiceRegistry;
use NM\Services\Newsletter\Models\Event;

final class NewsletterIntegrationManager
{
    public function __construct(private readonly IndependentServiceRegistry $services)
    {
    }

    public function integrateMissingTargets(): void
    {
        foreach (['articles', 'inventory-service'] as $target) {
            $definition = $this->services->get($target);
            $status = $this->services->status($target);
            if ($definition !== null && in_array($status, ['active', 'enabled', 'installed'], true)) {
                continue;
            }

            $this->runTool($target);
        }
    }

    private function runTool(string $target): void
    {
        $this->log($target, 'pending_manual', null);
    }

    private function log(string $target, string $result, ?string $reason): void
    {
        Event::create([
            'subscriber_id' => null,
            'email_hash' => null,
            'event_type' => 'integration_' . $target . '_' . $result,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }
}
