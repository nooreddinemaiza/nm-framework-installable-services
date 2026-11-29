<?php

declare(strict_types=1);

namespace NM\Services\Quotes\Migrations;

use Core\Database\Schema\Blueprint;
use Core\Database\Schema\Migration;
use Core\Database\Schema\SchemaBuilderInterface;
use NM\Services\Quotes\Models\LegacyInventoryCategory;
use NM\Services\Quotes\Models\LegacyInventoryProduct;
use NM\Services\Quotes\Models\LegacyInventoryVariant;
use NM\Services\Quotes\Models\QuoteCatalogItem;
use NM\Services\Quotes\Models\QuoteCategory;
use NM\Services\Quotes\Models\QuoteHistoryRecord;
use NM\Services\Quotes\Models\QuoteItemOption;
use NM\Services\Quotes\Models\QuoteItemRecord;
use NM\Services\Quotes\Models\QuoteRecord;
use RuntimeException;

final class CreateQuotesCommerceTables extends Migration
{
    public function up(SchemaBuilderInterface $schema): void
    {
        if (!$schema->hasTable('quotes') || !$schema->hasTable('quote_items')) {
            throw new RuntimeException('Les tables historiques des devis doivent exister avant la migration du catalogue.');
        }

        $this->addColumns($schema);
        $this->createTables($schema);
        $categoryMap = $this->importCategories($schema);
        $this->importProducts($schema, $categoryMap);
        $this->attachHistoricalLines();
        $this->migrateStatuses();
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $this->restoreMigratedStatuses();

        foreach ([
            'quote_request_attachments',
            'quote_response_lines',
            'quote_responses',
            'quote_item_options',
            'quote_catalog_items',
            'quote_categories',
        ] as $table) {
            $schema->dropIfExists($table);
        }
    }

    private function addColumns(SchemaBuilderInterface $schema): void
    {
        $quoteColumns = [
            'desired_date' => static fn(Blueprint $table) => $table->date('desired_date')->nullable(),
            'customer_budget' => static fn(Blueprint $table) => $table->decimal('customer_budget', 20, 2)->nullable(),
            'source' => static fn(Blueprint $table) => $table->string('source', 40)->nullable(),
        ];
        foreach ($quoteColumns as $name => $definition) {
            if (!$schema->hasColumn('quotes', $name)) {
                $schema->alter('quotes', static function (Blueprint $table) use ($definition): void {
                    $definition($table);
                });
            }
        }

        $lineColumns = [
            'catalog_item_id' => static fn(Blueprint $table) => $table->integer('catalog_item_id')->unsigned()->nullable(),
            'options_snapshot' => static fn(Blueprint $table) => $table->json('options_snapshot')->nullable(),
        ];
        foreach ($lineColumns as $name => $definition) {
            if (!$schema->hasColumn('quote_items', $name)) {
                $schema->alter('quote_items', static function (Blueprint $table) use ($definition): void {
                    $definition($table);
                });
            }
        }
    }

    private function createTables(SchemaBuilderInterface $schema): void
    {
        if (!$schema->hasTable('quote_categories')) {
            $schema->create('quote_categories', static function (Blueprint $table): void {
                $table->id()->unsigned();
                $table->integer('parent_id')->unsigned()->nullable();
                $table->integer('source_category_id')->unsigned()->nullable()->unique();
                $table->string('name', 190);
                $table->string('slug', 220)->unique();
                $table->text('description')->nullable();
                $table->string('status', 20)->default('active');
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
                $table->index(['parent_id', 'status', 'sort_order'], 'quote_categories_parent_status_order_index');
                $table->foreign('parent_id')->references('id')->on('quote_categories')->nullOnDelete();
            });
        }

        if (!$schema->hasTable('quote_catalog_items')) {
            $schema->create('quote_catalog_items', static function (Blueprint $table): void {
                $table->id()->unsigned();
                $table->integer('category_id')->unsigned()->nullable();
                $table->integer('source_product_id')->unsigned()->nullable()->unique();
                $table->string('item_type', 20);
                $table->string('name', 190);
                $table->string('slug', 220)->unique();
                $table->string('reference', 190)->nullable();
                $table->string('short_description', 500)->nullable();
                $table->mediumText('description')->nullable();
                $table->string('image_url', 1000)->nullable();
                $table->string('price_mode', 20)->default('quote');
                $table->decimal('indicative_price', 20, 2)->nullable();
                $table->char('currency', 3)->default('MAD');
                $table->string('status', 20)->default('draft');
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
                $table->index(['item_type', 'status', 'sort_order'], 'quote_catalog_type_status_order_index');
                $table->index(['category_id', 'status'], 'quote_catalog_category_status_index');
                $table->foreign('category_id')->references('id')->on('quote_categories')->nullOnDelete();
            });
        }

        if (!$schema->hasTable('quote_item_options')) {
            $schema->create('quote_item_options', static function (Blueprint $table): void {
                $table->id()->unsigned();
                $table->integer('catalog_item_id')->unsigned();
                $table->string('group_name', 120);
                $table->string('label', 190);
                $table->decimal('price_impact', 20, 2)->default('0.00');
                $table->boolean('is_required')->default(false);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('position')->default(0);
                $table->timestamps();
                $table->uniqueCombo(['catalog_item_id', 'group_name', 'label'], 'quote_item_options_group_label_unique');
                $table->index(['catalog_item_id', 'group_name', 'position'], 'quote_item_options_item_group_index');
                $table->foreign('catalog_item_id')->references('id')->on('quote_catalog_items')->cascadeOnDelete();
            });
        }

        if (!$schema->hasTable('quote_responses')) {
            $schema->create('quote_responses', static function (Blueprint $table): void {
                $table->id()->unsigned();
                $table->integer('quote_id')->unsigned();
                $table->unsignedInteger('version');
                $table->string('status', 20)->default('draft');
                $table->char('currency', 3)->default('MAD');
                $table->decimal('subtotal', 20, 2)->default('0.00');
                $table->decimal('discount_total', 20, 2)->default('0.00');
                $table->decimal('tax_total', 20, 2)->default('0.00');
                $table->decimal('total', 20, 2)->default('0.00');
                $table->text('terms')->nullable();
                $table->date('valid_until')->nullable();
                $table->dateTime('sent_at')->nullable();
                $table->foreignId('created_by')->nullable();
                $table->timestamps();
                $table->uniqueCombo(['quote_id', 'version'], 'quote_responses_quote_version_unique');
                $table->index(['quote_id', 'status'], 'quote_responses_quote_status_index');
                $table->foreign('quote_id')->references('id')->on('quotes')->cascadeOnDelete();
            });
        }

        if (!$schema->hasTable('quote_response_lines')) {
            $schema->create('quote_response_lines', static function (Blueprint $table): void {
                $table->id()->unsigned();
                $table->integer('response_id')->unsigned();
                $table->integer('request_line_id')->unsigned()->nullable();
                $table->string('item_name', 190);
                $table->string('item_reference', 190)->nullable();
                $table->text('description')->nullable();
                $table->decimal('quantity', 20, 6)->default('1.000000');
                $table->decimal('unit_price', 20, 2)->default('0.00');
                $table->string('discount_type', 20)->default('none');
                $table->decimal('discount_value', 20, 6)->default('0.000000');
                $table->decimal('tax_rate', 8, 4)->default('0.0000');
                $table->decimal('tax_amount', 20, 2)->default('0.00');
                $table->decimal('line_subtotal', 20, 2)->default('0.00');
                $table->decimal('line_total', 20, 2)->default('0.00');
                $table->unsignedInteger('position')->default(0);
                $table->timestamps();
                $table->index(['response_id', 'position'], 'quote_response_lines_response_position_index');
                $table->foreign('response_id')->references('id')->on('quote_responses')->cascadeOnDelete();
            });
        }

        if (!$schema->hasTable('quote_request_attachments')) {
            $schema->create('quote_request_attachments', static function (Blueprint $table): void {
                $table->id()->unsigned();
                $table->integer('quote_id')->unsigned();
                $table->string('original_name', 255);
                $table->string('storage_path', 500)->unique();
                $table->string('mime_type', 80);
                $table->unsignedInteger('file_size');
                $table->timestamp('created_at')->nullable();
                $table->index(['quote_id', 'created_at'], 'quote_request_attachments_quote_created_index');
                $table->foreign('quote_id')->references('id')->on('quotes')->cascadeOnDelete();
            });
        }
    }

    /**
     * @return array<int, int> Legacy category id => quote category id
     */
    private function importCategories(SchemaBuilderInterface $schema): array
    {
        if (!$schema->hasTable('catalog_categories')) {
            return [];
        }

        $legacy = LegacyInventoryCategory::query()->orderBy('id')->get();
        $mapping = [];
        foreach ($legacy as $category) {
            $oldId = (int) $category->getAttribute('id');
            $existing = QuoteCategory::query()->where('source_category_id', '=', $oldId)->first();
            if ($existing !== null) {
                $mapping[$oldId] = (int) $existing->getAttribute('id');
                continue;
            }

            $name = trim((string) $category->getAttribute('name'));
            if ($name === '') {
                continue;
            }
            $sourceStatus = (string) ($category->getAttribute('status') ?? 'active');
            $status = in_array($sourceStatus, ['active', 'draft', 'archived'], true)
                ? $sourceStatus
                : ($sourceStatus === 'active' ? 'active' : 'draft');
            $target = QuoteCategory::create([
                'source_category_id' => $oldId,
                'parent_id' => null,
                'name' => $name,
                'slug' => $this->uniqueSlug($name, 'quote_categories', $oldId),
                'description' => null,
                'status' => $status,
                'sort_order' => (int) ($category->getAttribute('sort_order') ?? 0),
            ]);
            $mapping[$oldId] = (int) $target->getAttribute('id');
        }

        foreach ($legacy as $category) {
            $oldId = (int) $category->getAttribute('id');
            $oldParentId = (int) ($category->getAttribute('parent_id') ?? 0);
            if ($oldParentId > 0 && isset($mapping[$oldId], $mapping[$oldParentId])) {
                $target = QuoteCategory::find($mapping[$oldId]);
                $target?->update(['parent_id' => $mapping[$oldParentId]]);
            }
        }

        return $mapping;
    }

    /** @param array<int, int> $categoryMap */
    private function importProducts(SchemaBuilderInterface $schema, array $categoryMap): void
    {
        if (!$schema->hasTable('catalog_products')) {
            return;
        }

        $variantsByProduct = [];
        if ($schema->hasTable('catalog_variants')) {
            foreach (LegacyInventoryVariant::query()->orderBy('id')->get() as $variant) {
                if ((string) $variant->getAttribute('status') !== 'active') {
                    continue;
                }
                $variantsByProduct[(int) $variant->getAttribute('product_id')][] = $variant;
            }
        }

        foreach (LegacyInventoryProduct::query()->orderBy('id')->get() as $product) {
            $sourceId = (int) $product->getAttribute('id');
            if ($sourceId < 1) {
                continue;
            }
            $name = trim((string) $product->getAttribute('name'));
            if ($name === '') {
                continue;
            }

            $variants = $variantsByProduct[$sourceId] ?? [];
            usort($variants, static function ($left, $right): int {
                $defaultOrder = (int) $right->getAttribute('is_default') <=> (int) $left->getAttribute('is_default');
                return $defaultOrder !== 0
                    ? $defaultOrder
                    : (int) $left->getAttribute('id') <=> (int) $right->getAttribute('id');
            });
            $defaultVariant = $variants[0] ?? null;
            $price = $defaultVariant?->getAttribute('price');
            $hasPrice = $price !== null && is_numeric($price);
            $description = trim((string) ($product->getAttribute('description') ?? ''));
            $originalSlug = trim((string) ($product->getAttribute('slug') ?? '')) ?: $name;

            $item = QuoteCatalogItem::query()->where('source_product_id', '=', $sourceId)->first() ?? QuoteCatalogItem::create([
                'category_id' => isset($categoryMap[(int) $product->getAttribute('category_id')])
                    ? $categoryMap[(int) $product->getAttribute('category_id')]
                    : null,
                'source_product_id' => $sourceId,
                'item_type' => 'product',
                'name' => $name,
                'slug' => $this->uniqueSlug($originalSlug, 'quote_catalog_items', $sourceId),
                'reference' => $defaultVariant?->getAttribute('sku'),
                'short_description' => $description !== '' ? substr($description, 0, 500) : null,
                'description' => $description !== '' ? $description : null,
                'image_url' => null,
                'price_mode' => $hasPrice ? 'fixed' : 'quote',
                'indicative_price' => $hasPrice ? number_format((float) $price, 2, '.', '') : null,
                'currency' => strtoupper((string) ($defaultVariant?->getAttribute('currency') ?? 'MAD')),
                'status' => (string) $product->getAttribute('status') === 'active' ? 'active' : 'draft',
                'sort_order' => 0,
            ]);

            if (count($variants) > 1) {
                $basePrice = $hasPrice ? (float) $price : 0.0;
                foreach ($variants as $position => $variant) {
                    $label = trim((string) ($variant->getAttribute('label') ?: $variant->getAttribute('sku')));
                    if (QuoteItemOption::query()
                        ->where('catalog_item_id', '=', (int) $item->getAttribute('id'))
                        ->where('group_name', '=', 'Variante')
                        ->where('label', '=', $label)
                        ->first() !== null) {
                        continue;
                    }
                    $variantPrice = is_numeric($variant->getAttribute('price'))
                        ? (float) $variant->getAttribute('price')
                        : $basePrice;
                    QuoteItemOption::create([
                        'catalog_item_id' => (int) $item->getAttribute('id'),
                        'group_name' => 'Variante',
                        'label' => $label,
                        'price_impact' => number_format($variantPrice - $basePrice, 2, '.', ''),
                        'is_required' => true,
                        'is_active' => true,
                        'position' => $position,
                    ]);
                }
            }
        }
    }

    private function attachHistoricalLines(): void
    {
        foreach (QuoteItemRecord::query()->where('item_type', '=', 'product')->get() as $line) {
            $sourceId = (int) ($line->getAttribute('item_id') ?? 0);
            if ($sourceId < 1) {
                continue;
            }
            $catalogItem = QuoteCatalogItem::query()->where('source_product_id', '=', $sourceId)->first();
            if ($catalogItem !== null) {
                $line->update(['catalog_item_id' => (int) $catalogItem->getAttribute('id')]);
            }
        }
    }

    private function migrateStatuses(): void
    {
        foreach ([
            'pending' => 'new',
            'processing' => 'in_progress',
            'expired' => 'archived',
            'cancelled' => 'archived',
        ] as $oldStatus => $newStatus) {
            foreach (QuoteRecord::query()->where('status', '=', $oldStatus)->get() as $quote) {
                $quote->update(['status' => $newStatus]);
                QuoteHistoryRecord::create([
                    'quote_id' => (int) $quote->getAttribute('id'),
                    'user_id' => null,
                    'action' => 'status_migrated',
                    'description' => "Statut migré de {$oldStatus} vers {$newStatus}.",
                    'old_values' => json_encode(['status' => $oldStatus], JSON_UNESCAPED_UNICODE),
                    'new_values' => json_encode(['status' => $newStatus], JSON_UNESCAPED_UNICODE),
                    'created_at' => gmdate('Y-m-d H:i:s'),
                ]);
            }
        }
    }

    private function restoreMigratedStatuses(): void
    {
        if (!QuoteHistoryRecord::query()->where('action', '=', 'status_migrated')->first()) {
            return;
        }
        foreach (QuoteHistoryRecord::query()->where('action', '=', 'status_migrated')->get() as $history) {
            $old = json_decode((string) $history->getAttribute('old_values'), true);
            $new = json_decode((string) $history->getAttribute('new_values'), true);
            $quote = QuoteRecord::find((int) $history->getAttribute('quote_id'));
            if ($quote !== null && is_array($old) && is_array($new)
                && (string) $quote->getAttribute('status') === (string) ($new['status'] ?? '')
                && is_string($old['status'] ?? null)) {
                $quote->update(['status' => $old['status']]);
            }
        }
    }

    private function uniqueSlug(string $value, string $table, int $seed): string
    {
        if (function_exists('iconv')) {
            $transliterated = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
            if (is_string($transliterated)) {
                $value = $transliterated;
            }
        }
        $slug = strtolower(trim($value));
        $slug = preg_replace('/[^a-z0-9]+/i', '-', $slug) ?? '';
        $slug = trim($slug, '-');
        if ($slug === '') {
            $slug = 'element-' . $seed;
        }
        $base = substr($slug, 0, 200);
        $candidate = $base;
        $suffix = 1;
        while (QuoteCategory::table($table)->where('slug', '=', $candidate)->first() !== null) {
            $candidate = substr($base, 0, 190) . '-' . $seed . '-' . $suffix++;
        }
        return $candidate;
    }
}
