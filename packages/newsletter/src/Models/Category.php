<?php

declare(strict_types=1);

namespace NM\Services\Newsletter\Models;

use Core\Database\Model;

final class Category extends Model
{
    protected static string $table = 'newsletter_categories';
    protected static bool $timestamps = true;
}
