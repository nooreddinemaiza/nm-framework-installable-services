<?php

declare(strict_types=1);

namespace NM\Services\Newsletter\Models;

use Core\Database\Model;

final class Subscriber extends Model
{
    protected static string $table = 'newsletter_subscribers';
    protected static bool $timestamps = true;

    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_UNSUBSCRIBED = 'unsubscribed';
    public const STATUS_DELETED = 'deleted';
}
