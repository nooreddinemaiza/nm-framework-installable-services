<?php

declare(strict_types=1);

namespace NM\Services\Newsletter\Models;

use Core\Database\Model;

final class Token extends Model
{
    protected static string $table = 'newsletter_tokens';
    protected static bool $timestamps = true;
}
