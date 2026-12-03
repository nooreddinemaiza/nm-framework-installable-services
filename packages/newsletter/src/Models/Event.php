<?php

declare(strict_types=1);

namespace NM\Services\Newsletter\Models;

use Core\Database\Model;

final class Event extends Model
{
    protected static string $table = 'newsletter_events';
    protected static bool $timestamps = false;
}
