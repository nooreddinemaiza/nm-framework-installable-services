<?php

declare(strict_types=1);

namespace NM\Services\InventoryService\Catalog;

use App\Seo\SitemapProviderInterface;

final class CatalogSitemapProvider implements SitemapProviderInterface
{
    public function __construct(private readonly CatalogService $catalog)
    {
    }

    public function entries(): iterable
    {
        return $this->catalog->publicSitemapEntries();
    }
}
