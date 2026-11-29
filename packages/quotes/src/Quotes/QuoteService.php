<?php

declare(strict_types=1);

namespace NM\Services\Quotes\Quotes;

use NM\Services\Quotes\Models\QuoteRecord;
use NM\Services\Quotes\Models\QuoteItemRecord;
use NM\Services\Quotes\Models\QuoteCatalogItem;
use NM\Services\Quotes\Quotes\Domain\QuoteState;
use Core\Database\Connection;
use InvalidArgumentException;
use RuntimeException;

final class QuoteService
{
    public function __construct(
        private readonly QuoteRepository $repository,
        private readonly QuoteConfigurationStore $configuration,
        private readonly Connection $connection,
    ) {
    }

    /** @param array<string, mixed> $data @param list<array<string, mixed>> $items */
    public function create(array $data, array $items, ?int $userId = null): QuoteRecord
    {
        $config = $this->configuration->values();
        if (!$config['public_requests_enabled'] && $userId === null) {
            throw new RuntimeException('Les demandes de devis publiques sont désactivées.');
        }
        if ($userId === null && !$config['allow_anonymous']) {
            throw new RuntimeException('Les demandes de devis anonymes ne sont pas autorisées.');
        }
        $source = trim((string) ($data['source'] ?? ''));
        if ($userId === null && $source !== '') {
            $sourceSetting = match ($source) {
                'product' => 'product_requests_enabled',
                'category' => 'category_requests_enabled',
                'brand' => 'brand_requests_enabled',
                default => null,
            };
            if ($sourceSetting !== null && !$config[$sourceSetting]) {
                throw new RuntimeException('Les demandes de devis depuis cette page sont désactivées.');
            }
        }
        if (count($items) < 1) {
            throw new InvalidArgumentException('Chaque devis doit contenir au moins une ligne.');
        }
        if (count($items) > (int) $config['max_lines']) {
            throw new InvalidArgumentException('Le nombre maximal de lignes du devis est dépassé.');
        }

        $customerName = trim((string) ($data['customer_name'] ?? ''));
        $customerEmail = trim((string) ($data['customer_email'] ?? ''));
        $customerPhone = trim((string) ($data['customer_phone'] ?? ''));
        if ($customerName === '' || strlen($customerName) > 190) {
            throw new InvalidArgumentException('Le nom du demandeur est obligatoire.');
        }
        if (!filter_var($customerEmail, FILTER_VALIDATE_EMAIL) || strlen($customerEmail) > 190) {
            throw new InvalidArgumentException('L’adresse e-mail du demandeur est invalide.');
        }
        if ($config['require_phone'] && $customerPhone === '') {
            throw new InvalidArgumentException('Le numéro de téléphone est obligatoire.');
        }

        $currency = strtoupper(trim((string) ($data['currency'] ?? $config['default_currency'])));
        if (!preg_match('/^[A-Z]{3}$/D', $currency)) {
            throw new InvalidArgumentException('Devise invalide.');
        }
        $desiredDate = $this->dateOnly($data['desired_date'] ?? null);
        $budgetValue = $data['customer_budget'] ?? null;
        $budget = null;
        if ($budgetValue !== null && $budgetValue !== '') {
            $budget = filter_var($budgetValue, FILTER_VALIDATE_FLOAT);
            if ($budget === false || !is_finite((float) $budget) || $budget < 0) {
                throw new InvalidArgumentException('Le budget estimé est invalide.');
            }
        }
        $source = trim((string) ($data['source'] ?? 'catalog'));
        if ($source !== '' && strlen($source) > 40) {
            throw new InvalidArgumentException('La source de la demande est invalide.');
        }

        $normalizedItems = [];
        foreach ($items as $item) {
            $normalizedItems[] = $this->normalizeItem($item, (int) $config['max_quantity_per_line']);
        }
        $totals = $this->calculateTotals($normalizedItems);
        $validityDays = (int) $config['default_validity_days'];

        return $this->connection->transaction(function () use (
            $data,
            $customerName,
            $customerEmail,
            $customerPhone,
            $currency,
            $totals,
            $normalizedItems,
            $validityDays,
            $userId,
            $desiredDate,
            $budget,
            $source,
        ): QuoteRecord {
            $quote = $this->repository->create([
                'reference' => $this->reference(),
                'customer_id' => isset($data['customer_id']) ? (int) $data['customer_id'] : null,
                'customer_name' => $customerName,
                'customer_email' => $customerEmail,
                'customer_phone' => $customerPhone !== '' ? $customerPhone : null,
                'customer_company' => trim((string) ($data['customer_company'] ?? '')) ?: null,
                'customer_address' => trim((string) ($data['customer_address'] ?? '')) ?: null,
                'desired_date' => $desiredDate,
                'customer_budget' => $budget === null ? null : number_format((float) $budget, 2, '.', ''),
                'source' => $source !== '' ? $source : null,
                'status' => QuoteState::PENDING,
                'currency' => $currency,
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'tax_total' => $totals['tax_total'],
                'total' => $totals['total'],
                'customer_note' => trim((string) ($data['customer_note'] ?? '')) ?: null,
                'internal_note' => trim((string) ($data['internal_note'] ?? '')) ?: null,
                'expires_at' => gmdate('Y-m-d H:i:s', time() + $validityDays * 86400),
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            $quoteId = (int) $quote->getAttribute('id');
            $this->repository->replaceItems($quoteId, $normalizedItems);
            $this->repository->addHistory(
                $quoteId,
                $userId,
                'created',
                'Devis créé.',
                null,
                ['status' => QuoteState::PENDING, 'reference' => $quote->getAttribute('reference')]
            );
            return $quote;
        });
    }

    public function transition(QuoteRecord $quote, string $status, ?int $userId = null): QuoteRecord
    {
        $from = (string) $quote->getAttribute('status');
        $status = QuoteState::canonical($status);
        if (!QuoteState::allows($from, $status)) {
            throw new InvalidArgumentException("Transition du devis interdite : {$from} -> {$status}.");
        }
        if ($status === QuoteState::ACCEPTED && $this->isExpired($quote)) {
            throw new InvalidArgumentException('Un devis expiré ne peut pas être accepté sans renouvellement.');
        }
        $updated = $this->repository->update($quote, ['status' => $status, 'updated_by' => $userId]);
        $this->repository->addHistory(
            (int) $quote->getAttribute('id'),
            $userId,
            'status_changed',
            "Statut modifié de {$from} vers {$status}.",
            ['status' => $from],
            ['status' => $status]
        );
        return $updated;
    }

    /** @param array<string, mixed> $data @param list<array<string, mixed>>|null $items */
    public function update(QuoteRecord $quote, array $data, ?array $items = null, ?int $userId = null): QuoteRecord
    {
        $config = $this->configuration->values();
        $attributes = [];
        foreach ([
            'customer_name', 'customer_email', 'customer_phone', 'customer_company',
            'customer_address', 'customer_note', 'internal_note', 'currency',
            'desired_date', 'customer_budget', 'source',
        ] as $field) {
            if (array_key_exists($field, $data)) {
                if (!is_scalar($data[$field])) {
                    throw new InvalidArgumentException('Une information du demandeur est invalide.');
                }
                $attributes[$field] = trim((string) $data[$field]) ?: null;
            }
        }
        foreach ([
            'customer_name' => 190,
            'customer_email' => 190,
            'customer_phone' => 40,
            'customer_company' => 190,
            'customer_address' => 1000,
            'customer_note' => 5000,
            'internal_note' => 5000,
        ] as $field => $maximum) {
            if (isset($attributes[$field]) && strlen((string) $attributes[$field]) > $maximum) {
                throw new InvalidArgumentException('Une information du demandeur dépasse la longueur autorisée.');
            }
        }
        if (array_key_exists('customer_name', $attributes) && $attributes['customer_name'] === null) {
            throw new InvalidArgumentException('Le nom du demandeur est obligatoire.');
        }
        if (array_key_exists('customer_email', $attributes)
            && ($attributes['customer_email'] === null
                || !filter_var((string) $attributes['customer_email'], FILTER_VALIDATE_EMAIL))) {
            throw new InvalidArgumentException('L’adresse e-mail du demandeur est invalide.');
        }
        if (array_key_exists('currency', $attributes)) {
            if ($attributes['currency'] === null) {
                throw new InvalidArgumentException('Devise invalide.');
            }
            if (array_key_exists('desired_date', $attributes)) {
                $attributes['desired_date'] = $this->dateOnly($attributes['desired_date']);
            }
            if (array_key_exists('customer_budget', $attributes)) {
                $budget = $attributes['customer_budget'];
                if ($budget === null || $budget === '') {
                    $attributes['customer_budget'] = null;
                } else {
                    $number = filter_var($budget, FILTER_VALIDATE_FLOAT);
                    if ($number === false || !is_finite((float) $number) || $number < 0) {
                        throw new InvalidArgumentException('Le budget estimé est invalide.');
                    }
                    $attributes['customer_budget'] = number_format((float) $number, 2, '.', '');
                }
            }
            if (isset($attributes['source']) && strlen((string) $attributes['source']) > 40) {
                throw new InvalidArgumentException('La source de la demande est invalide.');
            }
            $attributes['currency'] = strtoupper((string) $attributes['currency']);
            if (!preg_match('/^[A-Z]{3}$/D', (string) $attributes['currency'])) {
                throw new InvalidArgumentException('Devise invalide.');
            }
        }
        if (array_key_exists('expires_at', $data)) {
            if (!is_scalar($data['expires_at'])) {
                throw new InvalidArgumentException('La date d’expiration est invalide.');
            }
            $expires = trim((string) $data['expires_at']);
            $timestamp = $expires === '' ? null : strtotime($expires);
            if ($expires !== '' && $timestamp === false) {
                throw new InvalidArgumentException('La date d’expiration est invalide.');
            }
            $attributes['expires_at'] = $timestamp === null ? null : gmdate('Y-m-d H:i:s', $timestamp);
        }
        $attributes['updated_by'] = $userId;

        $quoteId = (int) $quote->getAttribute('id');
        $existingItems = $this->repository->items($quoteId);
        $normalizedItems = null;
        $totals = [];
        if ($items !== null) {
            if ($items === []) {
                throw new InvalidArgumentException('Chaque devis doit contenir au moins une ligne.');
            }
            if (count($items) > (int) $config['max_lines']) {
                throw new InvalidArgumentException('Le nombre maximal de lignes du devis est dépassé.');
            }
            $existingById = [];
            foreach ($existingItems as $existingItem) {
                $existingById[(int) $existingItem->getAttribute('id')] = $existingItem;
            }
            $usedExistingIds = [];
            $normalizedItems = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    throw new InvalidArgumentException('Une ligne du devis est invalide.');
                }
                $existingItem = null;
                if (array_key_exists('quote_item_id', $item)) {
                    $existingItemId = filter_var($item['quote_item_id'], FILTER_VALIDATE_INT);
                    if ($existingItemId === false || !isset($existingById[$existingItemId])
                        || isset($usedExistingIds[$existingItemId])) {
                        throw new InvalidArgumentException('Une ligne sélectionnée ne fait pas partie de ce devis.');
                    }
                    $usedExistingIds[$existingItemId] = true;
                    $existingItem = $existingById[$existingItemId];
                }
                $normalizedItems[] = $this->normalizeItem(
                    $item,
                    (int) $config['max_quantity_per_line'],
                    $existingItem,
                );
            }
            $totals = $this->calculateTotals($normalizedItems);
            $attributes = array_merge($attributes, $totals);
        }

        return $this->connection->transaction(function () use (
            $quote,
            $quoteId,
            $attributes,
            $normalizedItems,
            $existingItems,
            $userId
        ): QuoteRecord {
            $old = $quote->toArray();
            $oldItems = array_map(static fn(QuoteItemRecord $item): array => $item->toArray(), $existingItems);
            $updated = $this->repository->update($quote, $attributes);
            if ($normalizedItems !== null) {
                $this->repository->replaceItems($quoteId, $normalizedItems);
            }
            $newItems = $normalizedItems === null
                ? null
                : $this->repository->items($quoteId);
            $this->repository->addHistory(
                $quoteId,
                $userId,
                'updated',
                'Informations ou lignes du devis modifiées.',
                ['quote' => $old, 'items' => $oldItems],
                [
                    'quote' => $updated->toArray(),
                    'items' => $newItems === null
                        ? null
                        : array_map(static fn(QuoteItemRecord $item): array => $item->toArray(), $newItems),
                ]
            );
            return $updated;
        });
    }

    public function convert(QuoteRecord $quote, ?int $userId = null): QuoteRecord
    {
        if ((string) $quote->getAttribute('status') !== QuoteState::ACCEPTED) {
            throw new InvalidArgumentException('Seul un devis accepté peut être converti.');
        }
        if ($quote->getAttribute('converted_order_id') !== null) {
            throw new InvalidArgumentException('Ce devis a déjà été converti.');
        }
        throw new RuntimeException('La conversion vers les ventes doit être confirmée par une application utilisant SalesPlatform.');
    }

    /** @return list<array<string, mixed>> */
    public function searchCatalog(?string $term, ?int $categoryId, ?int $brandId, int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        $query = QuoteCatalogItem::query()->where('status', '=', 'active');
        $term = trim((string) $term);
        if ($term !== '') {
            $query->where(function ($builder) use ($term): void {
                $builder->where('name', 'LIKE', '%' . $term . '%')
                    ->orWhere('reference', 'LIKE', '%' . $term . '%');
            });
        }
        if ($categoryId !== null) {
            $query->where('category_id', '=', $categoryId);
        }
        $products = $query->select(
            'id',
            'item_type',
            'name',
            'description',
            'reference',
            'price_mode',
            'indicative_price',
            'currency'
        )
            ->orderBy('name')
            ->limit($limit)
            ->get();

        return array_map(static function (QuoteCatalogItem $product): array {
            return [
                'id' => (int) $product->getAttribute('id'),
                'item_type' => (string) $product->getAttribute('item_type'),
                'name' => (string) $product->getAttribute('name'),
                'description' => (string) ($product->getAttribute('description') ?? ''),
                'reference' => $product->getAttribute('reference'),
                'price_mode' => (string) $product->getAttribute('price_mode'),
                'unit_price' => (string) ($product->getAttribute('indicative_price') ?? '0.00'),
                'currency' => (string) $product->getAttribute('currency'),
            ];
        }, $products);
    }

    /** @param array<string, mixed> $item */
    private function normalizeItem(
        array $item,
        int $maxQuantity,
        ?QuoteItemRecord $existingItem = null,
    ): array
    {
        $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($quantity === false || !is_finite((float) $quantity) || $quantity <= 0 || $quantity > $maxQuantity) {
            throw new InvalidArgumentException('Quantité de ligne invalide.');
        }

        $productId = $existingItem !== null
            ? (int) ($existingItem->getAttribute('item_id') ?? 0)
            : (isset($item['item_id']) ? (int) $item['item_id'] : 0);
        $catalogItemId = $existingItem !== null
            ? (int) ($existingItem->getAttribute('catalog_item_id') ?? 0)
            : (int) ($item['catalog_item_id'] ?? 0);
        if ($catalogItemId < 1 && $productId > 0) {
            $legacyCatalogItem = QuoteCatalogItem::query()
                ->where('source_product_id', '=', $productId)
                ->first();
            if ($legacyCatalogItem instanceof QuoteCatalogItem) {
                $catalogItemId = (int) $legacyCatalogItem->getAttribute('id');
            } else {
                $catalogItemId = $productId;
            }
        }
        $name = $existingItem !== null
            ? trim((string) $existingItem->getAttribute('item_name'))
            : trim((string) ($item['item_name'] ?? $item['name'] ?? ''));
        $description = $existingItem !== null
            ? (trim((string) ($existingItem->getAttribute('description') ?? '')) ?: null)
            : (trim((string) ($item['description'] ?? '')) ?: null);
        $itemReference = $existingItem !== null
            ? (trim((string) ($existingItem->getAttribute('item_reference') ?? '')) ?: null)
            : (trim((string) ($item['item_reference'] ?? '')) ?: null);
        $price = filter_var(
            $item['unit_price'] ?? $existingItem?->getAttribute('unit_price') ?? null,
            FILTER_VALIDATE_FLOAT,
        );

        if ($existingItem === null && $catalogItemId > 0) {
            $product = QuoteCatalogItem::query()
                ->where('id', '=', $catalogItemId)
                ->where('status', '=', 'active')
                ->first();
            if (!$product instanceof QuoteCatalogItem) {
                throw new InvalidArgumentException('Un produit ou service sélectionné n’est plus disponible.');
            }
            $name = trim((string) $product->getAttribute('name'));
            $description = trim((string) ($product->getAttribute('description') ?? '')) ?: $description;
            $itemReference = trim((string) ($product->getAttribute('reference') ?? '')) ?: null;
            $price = $price === false || $price === null
                ? (float) ($product->getAttribute('indicative_price') ?? 0)
                : $price;
        }
        if ($name === '' || strlen($name) > 190) {
            throw new InvalidArgumentException('Le nom d’une ligne est invalide.');
        }
        if ($price === false || !is_finite((float) $price) || $price < 0) {
            throw new InvalidArgumentException('Prix unitaire invalide.');
        }

        $discountType = (string) (
            $item['discount_type'] ?? $existingItem?->getAttribute('discount_type') ?? 'none'
        );
        if (!in_array($discountType, ['none', 'fixed', 'percent'], true)) {
            throw new InvalidArgumentException('Type de remise invalide.');
        }
        $discountValue = filter_var(
            $item['discount_value'] ?? $existingItem?->getAttribute('discount_value') ?? 0,
            FILTER_VALIDATE_FLOAT,
        );
        if ($discountValue === false || !is_finite((float) $discountValue)
            || $discountValue < 0 || ($discountType === 'percent' && $discountValue > 100)) {
            throw new InvalidArgumentException('Remise invalide.');
        }
        $taxRate = filter_var(
            $item['tax_rate'] ?? $existingItem?->getAttribute('tax_rate') ?? 0,
            FILTER_VALIDATE_FLOAT,
        );
        if ($taxRate === false || !is_finite((float) $taxRate) || $taxRate < 0 || $taxRate > 100) {
            throw new InvalidArgumentException('Taux de taxe invalide.');
        }

        $normalizedQuantity = number_format($quantity, 6, '.', '');
        $unitPrice = number_format($price, 2, '.', '');
        $lineSubtotal = $this->roundMoney((float) $quantity * (float) $unitPrice);
        $discount = $discountType === 'percent'
            ? $this->roundMoney($lineSubtotal * $discountValue / 100)
            : ($discountType === 'fixed' ? min($lineSubtotal, $discountValue) : 0.0);
        $taxAmount = $this->roundMoney(($lineSubtotal - $discount) * $taxRate / 100);

        return [
            'item_type' => $existingItem !== null
                ? (string) $existingItem->getAttribute('item_type')
                : (isset($product) && $product instanceof QuoteCatalogItem
                    ? (string) $product->getAttribute('item_type')
                    : (string) ($item['item_type'] ?? 'product')),
            'item_id' => $productId > 0 ? $productId : null,
            'catalog_item_id' => $catalogItemId > 0 ? $catalogItemId : null,
            'options_snapshot' => $existingItem !== null
                ? $existingItem->getAttribute('options_snapshot')
                : ($item['options_snapshot'] ?? null),
            'item_reference' => $itemReference,
            'item_name' => $name,
            'description' => $description,
            'quantity' => $normalizedQuantity,
            'unit_price' => $unitPrice,
            'discount_type' => $discountType,
            'discount_value' => number_format($discountValue, 6, '.', ''),
            'tax_rate' => number_format($taxRate, 4, '.', ''),
            'tax_amount' => number_format($taxAmount, 2, '.', ''),
            'line_subtotal' => number_format($lineSubtotal, 2, '.', ''),
            'line_total' => number_format($lineSubtotal - $discount + $taxAmount, 2, '.', ''),
        ];
    }

    /** @param list<array<string, mixed>> $items @return array<string, string> */
    private function calculateTotals(array $items): array
    {
        $subtotal = 0.0;
        $discount = 0.0;
        $tax = 0.0;
        foreach ($items as $item) {
            $subtotal += (float) $item['line_subtotal'];
            $discount += (float) $item['line_subtotal']
                - ((float) $item['line_total'] - (float) $item['tax_amount']);
            $tax += (float) $item['tax_amount'];
        }
        $total = $subtotal - $discount + $tax;
        return [
            'subtotal' => number_format($subtotal, 2, '.', ''),
            'discount_total' => number_format($discount, 2, '.', ''),
            'tax_total' => number_format($tax, 2, '.', ''),
            'total' => number_format($total, 2, '.', ''),
        ];
    }

    private function roundMoney(float $value): float
    {
        return round($value, 2, PHP_ROUND_HALF_UP);
    }

    private function dateOnly(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            throw new InvalidArgumentException('La date souhaitée est invalide.');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('La date souhaitée est invalide.');
        }
        return $value;
    }

    private function isExpired(QuoteRecord $quote): bool
    {
        $expires = $quote->getAttribute('expires_at');
        return is_string($expires) && strtotime($expires . ' UTC') !== false && strtotime($expires . ' UTC') < time();
    }

    private function reference(): string
    {
        do {
            $reference = 'DEV-' . strtoupper(bin2hex(random_bytes(8)));
        } while ($this->repository->findByReference($reference) !== null);
        return $reference;
    }
}
