<?php

declare(strict_types=1);

namespace NM\Services\Quotes\Models;

use Core\Database\Model;

final class QuoteRequestAttachment extends Model
{
    protected static string $table = 'quote_request_attachments';
    protected static bool $timestamps = false;
}
