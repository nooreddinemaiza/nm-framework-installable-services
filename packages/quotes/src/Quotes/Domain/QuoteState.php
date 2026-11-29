<?php

declare(strict_types=1);

namespace NM\Services\Quotes\Quotes\Domain;

use InvalidArgumentException;

final class QuoteState
{
    public const NEW = 'new';
    public const IN_PROGRESS = 'in_progress';
    public const ARCHIVED = 'archived';
    public const PENDING = self::NEW;
    public const PROCESSING = self::IN_PROGRESS;
    public const SENT = 'sent';
    public const ACCEPTED = 'accepted';
    public const REJECTED = 'rejected';
    public const CONVERTED = 'converted';
    public const EXPIRED = self::ARCHIVED;
    public const CANCELLED = self::ARCHIVED;

    private const TRANSITIONS = [
        self::NEW => [self::IN_PROGRESS, self::ARCHIVED],
        self::IN_PROGRESS => [self::NEW, self::SENT, self::ARCHIVED],
        self::SENT => [self::ACCEPTED, self::REJECTED, self::ARCHIVED],
        self::ACCEPTED => [self::CONVERTED, self::ARCHIVED],
        self::REJECTED => [self::IN_PROGRESS, self::ARCHIVED],
        self::ARCHIVED => [self::IN_PROGRESS],
        self::CONVERTED => [],
    ];

    private function __construct()
    {
    }

    public static function all(): array
    {
        return array_keys(self::TRANSITIONS);
    }

    public static function isKnown(string $status): bool
    {
        return isset(self::TRANSITIONS[$status]);
    }

    public static function allows(string $from, string $to): bool
    {
        $from = self::canonical($from);
        $to = self::canonical($to);
        if (!self::isKnown($from) || !self::isKnown($to)) {
            throw new InvalidArgumentException('Statut de devis inconnu.');
        }

        return in_array($to, self::TRANSITIONS[$from], true);
    }

    public static function canonical(string $status): string
    {
        return match ($status) {
            'pending' => self::NEW,
            'processing' => self::IN_PROGRESS,
            'expired', 'cancelled' => self::ARCHIVED,
            default => $status,
        };
    }
}
