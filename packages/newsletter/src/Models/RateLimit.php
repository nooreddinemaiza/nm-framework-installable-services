<?php

declare(strict_types=1);

namespace NM\Services\Newsletter\Models;

use Core\Database\Model;

final class RateLimit extends Model
{
    protected static string $table = 'newsletter_rate_limits';
    protected static bool $timestamps = false;
}
