<?php

declare(strict_types=1);

namespace NM\Services\Quotes\Quotes;

use InvalidArgumentException;
use NM\Services\Quotes\Models\QuoteRecord;
use RuntimeException;

final class QuoteCustomerAccess
{
    public function issue(QuoteRecord $quote): string
    {
        if ((int) $quote->getAttribute('id') < 1) {
            throw new InvalidArgumentException('Le devis demandé est invalide.');
        }

        $token = bin2hex(random_bytes(32));
        if (!$quote->update(['customer_access_token_hash' => hash('sha256', $token)])) {
            throw new RuntimeException('Impossible d’activer l’accès client sécurisé.');
        }

        return $token;
    }

    public function allows(QuoteRecord $quote, mixed $token): bool
    {
        $storedHash = $quote->getAttribute('customer_access_token_hash');
        if (!is_string($storedHash) || preg_match('/^[a-f0-9]{64}$/D', $storedHash) !== 1
            || !is_string($token) || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            return false;
        }

        return hash_equals($storedHash, hash('sha256', $token));
    }

    public function url(string $reference, string $token): string
    {
        $baseUrl = rtrim((string) env('APP_URL', ''), '/');
        if (!$this->isConfigured()) {
            throw new RuntimeException('APP_URL doit être configurée avec l’adresse publique du site pour envoyer un lien client.');
        }

        return $baseUrl . $this->path($reference, $token);
    }

    public function path(string $reference, string $token): string
    {
        return '/quotes/verification/' . rawurlencode($reference) . '?token=' . rawurlencode($token);
    }

    public function isConfigured(): bool
    {
        $baseUrl = (string) env('APP_URL', '');
        $parts = parse_url($baseUrl);

        return filter_var($baseUrl, FILTER_VALIDATE_URL) !== false
            && is_array($parts)
            && in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            && isset($parts['host'])
            && !isset($parts['query'])
            && !isset($parts['fragment'])
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }
}
