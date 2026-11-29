<?php

declare(strict_types=1);

namespace NM\Services\Quotes\Models;

use Core\Database\Model;

final class LegacyInventoryCategory extends Model
{
    protected static string $table = 'catalog_categories';
}
