<?php

declare(strict_types=1);

namespace NM\Services\Quotes\Quotes;

use Core\Database\Connection;
use InvalidArgumentException;
use NM\Services\Quotes\Models\QuoteCatalogItem;
use NM\Services\Quotes\Models\QuoteCategory;
use NM\Services\Quotes\Models\QuoteItemOption;

final class QuoteCatalogService
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return array<string, mixed>|null */
    public function detail(string $slug): ?array
    {
        $item = $this->findActiveBySlug($slug);
        return $item === null ? null : $this->present($item, true);
    }

    /** @return array<string, mixed>|null */
    public function detailById(int $id): ?array
    {
        $item = $this->findActive($id);
        return $item === null ? null : $this->present($item, true);
    }

    /**
     * @param array{term?: string, type?: string, category_id?: int, sort?: string, page?: int, per_page?: int} $filters
     * @return array{data: list<array<string, mixed>>, meta: array{page: int, per_page: int, total: int, pages: int}}
     */
    public function search(array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(48, max(1, (int) ($filters['per_page'] ?? 12)));
        $term = trim((string) ($filters['term'] ?? ''));
        if (strlen($term) > 190) {
            throw new InvalidArgumentException('Le terme de recherche est trop long.');
        }

        $query = QuoteCatalogItem::query()->where('status', '=', 'active');
        $type = (string) ($filters['type'] ?? 'all');
        if ($type !== '' && $type !== 'all') {
            if (!in_array($type, ['product', 'service', 'bundle'], true)) {
                throw new InvalidArgumentException('Le type de catalogue demandé est invalide.');
            }
            $query->where('item_type', '=', $type);
        }
        $categoryId = filter_var($filters['category_id'] ?? null, FILTER_VALIDATE_INT);
        if ($categoryId !== false && $categoryId !== null && $categoryId > 0) {
            $query->where('category_id', '=', $categoryId);
        }
        if ($term !== '') {
            $query->where(function ($builder) use ($term): void {
                $builder->where('name', 'LIKE', '%' . $term . '%')
                    ->orWhere('reference', 'LIKE', '%' . $term . '%')
                    ->orWhere('short_description', 'LIKE', '%' . $term . '%');
            });
        }

        $sort = (string) ($filters['sort'] ?? 'relevance');
        if (!in_array($sort, ['relevance', 'price_asc', 'price_desc', 'name_asc', 'name_desc'], true)) {
            throw new InvalidArgumentException('Le tri demandé est invalide.');
        }
        $total = $query->count();
        match ($sort) {
            'price_asc' => $query->orderBy('indicative_price')->orderBy('name'),
            'price_desc' => $query->orderBy('indicative_price', 'DESC')->orderBy('name'),
            'name_desc' => $query->orderBy('name', 'DESC'),
            default => $query->orderBy('name'),
        };
        $items = $query->offset(($page - 1) * $perPage)->limit($perPage)->get();

        return [
            'data' => array_map(fn(QuoteCatalogItem $item): array => $this->present($item), $items),
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'pages' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function categories(bool $includeInactive = false): array
    {
        $query = QuoteCategory::query();
        if (!$includeInactive) {
            $query->where('status', '=', 'active');
        }
        return array_map(
            static fn(QuoteCategory $category): array => $category->toArray(),
            $query->orderBy('sort_order')->orderBy('name')->get(),
        );
    }

    public function findActiveBySlug(string $slug): ?QuoteCatalogItem
    {
        return QuoteCatalogItem::query()
            ->where('slug', '=', $slug)
            ->where('status', '=', 'active')
            ->first();
    }

    public function findActive(int $id): ?QuoteCatalogItem
    {
        return QuoteCatalogItem::query()
            ->where('id', '=', $id)
            ->where('status', '=', 'active')
            ->first();
    }

    public function findByLegacyProductId(int $id): ?QuoteCatalogItem
    {
        return QuoteCatalogItem::query()->where('source_product_id', '=', $id)->first();
    }

    /** @return list<QuoteItemOption> */
    public function options(int $itemId, bool $activeOnly = true): array
    {
        $query = QuoteItemOption::query()->where('catalog_item_id', '=', $itemId);
        if ($activeOnly) {
            $query->where('is_active', '=', true);
        }
        return $query->orderBy('group_name')->orderBy('position')->orderBy('id')->get();
    }

    /**
     * Resolve public cart lines exclusively from the server-side catalogue.
     *
     * @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    public function normalizePublicItems(array $items): array
    {
        if ($items === [] || count($items) > 100) {
            throw new InvalidArgumentException('Sélectionnez entre 1 et 100 offres.');
        }

        $normalized = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException('Une offre sélectionnée est invalide.');
            }
            $catalogItem = $this->resolveItem($item);
            if (!$catalogItem instanceof QuoteCatalogItem) {
                throw new InvalidArgumentException('Une offre sélectionnée n’est plus disponible.');
            }
            $quantity = filter_var($item['quantity'] ?? 1, FILTER_VALIDATE_FLOAT);
            if ($quantity === false || !is_finite((float) $quantity) || $quantity <= 0 || $quantity > 1000000) {
                throw new InvalidArgumentException('La quantité demandée est invalide.');
            }

            $selectedOptions = $item['option_ids'] ?? [];
            if (!is_array($selectedOptions) || !array_is_list($selectedOptions)) {
                throw new InvalidArgumentException('Les options sélectionnées sont invalides.');
            }
            $optionRows = $this->options((int) $catalogItem->getAttribute('id'));
            $selected = $this->validateSelectedOptions($optionRows, $selectedOptions);
            $price = (string) $catalogItem->getAttribute('price_mode') === 'fixed'
                ? (float) ($catalogItem->getAttribute('indicative_price') ?? 0)
                : 0.0;
            foreach ($selected as $option) {
                $price += (float) $option->getAttribute('price_impact');
            }
            if ($price < 0) {
                throw new InvalidArgumentException('Les options sélectionnées donnent un prix négatif.');
            }

            $normalized[] = [
                'item_type' => (string) $catalogItem->getAttribute('item_type'),
                'catalog_item_id' => (int) $catalogItem->getAttribute('id'),
                'item_id' => null,
                'item_reference' => $catalogItem->getAttribute('reference'),
                'item_name' => (string) $catalogItem->getAttribute('name'),
                'description' => $catalogItem->getAttribute('description')
                    ?? $catalogItem->getAttribute('short_description'),
                'quantity' => $quantity,
                'unit_price' => number_format($price, 2, '.', ''),
                'discount_type' => 'none',
                'discount_value' => 0,
                'tax_rate' => 0,
                'options_snapshot' => json_encode(
                    array_map(static fn(QuoteItemOption $option): array => [
                        'group' => (string) $option->getAttribute('group_name'),
                        'label' => (string) $option->getAttribute('label'),
                        'price_impact' => (string) $option->getAttribute('price_impact'),
                    ], $selected),
                    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                ),
            ];
        }

        return $normalized;
    }

    /** @param array<string, mixed> $item */
    private function resolveItem(array $item): ?QuoteCatalogItem
    {
        $id = filter_var($item['catalog_item_id'] ?? null, FILTER_VALIDATE_INT);
        if ($id !== false && $id !== null && $id > 0) {
            return $this->findActive((int) $id);
        }

        $legacyId = filter_var($item['legacy_product_id'] ?? $item['item_id'] ?? null, FILTER_VALIDATE_INT);
        if ($legacyId === false || $legacyId === null || $legacyId < 1) {
            return null;
        }

        $itemByLegacyId = $this->findByLegacyProductId((int) $legacyId);
        if ($itemByLegacyId !== null && (string) $itemByLegacyId->getAttribute('status') === 'active') {
            return $itemByLegacyId;
        }

        return $this->findActive((int) $legacyId);
    }

    /**
     * @param list<QuoteItemOption> $available
     * @param list<mixed> $ids
     * @return list<QuoteItemOption>
     */
    private function validateSelectedOptions(array $available, array $ids): array
    {
        $byId = [];
        $requiredGroups = [];
        foreach ($available as $option) {
            $id = (int) $option->getAttribute('id');
            $byId[$id] = $option;
            if ((bool) $option->getAttribute('is_required')) {
                $requiredGroups[(string) $option->getAttribute('group_name')] = true;
            }
        }

        $selected = [];
        $selectedGroups = [];
        foreach ($ids as $rawId) {
            $id = filter_var($rawId, FILTER_VALIDATE_INT);
            if ($id === false || !isset($byId[$id])) {
                throw new InvalidArgumentException('Une option sélectionnée n’est plus disponible.');
            }
            $option = $byId[$id];
            $group = (string) $option->getAttribute('group_name');
            if (isset($selectedGroups[$group])) {
                throw new InvalidArgumentException('Une seule option peut être choisie par groupe.');
            }
            $selectedGroups[$group] = true;
            $selected[] = $option;
        }

        foreach (array_keys($requiredGroups) as $group) {
            if (!isset($selectedGroups[$group])) {
                throw new InvalidArgumentException('Choisissez une option dans le groupe « ' . $group . ' ».');
            }
        }

        return $selected;
    }

    /** @return array<string, mixed> */
    private function present(QuoteCatalogItem $item, bool $includeOptions = false): array
    {
        $data = $item->toArray();
        if ($includeOptions) {
            $data['options'] = array_map(
                static fn(QuoteItemOption $option): array => $option->toArray(),
                $this->options((int) $item->getAttribute('id')),
            );
        }
        return $data;
    }

    /** @param array<string, mixed> $data */
    public function saveCategory(array $data, ?int $id = null): QuoteCategory
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '' || strlen($name) > 190) {
            throw new InvalidArgumentException('Le nom de la catégorie est obligatoire et limité à 190 caractères.');
        }
        $description = trim((string) ($data['description'] ?? ''));
        if (strlen($description) > 5000) {
            throw new InvalidArgumentException('La description de la catégorie dépasse 5 000 caractères.');
        }
        $status = (string) ($data['status'] ?? 'active');
        if (!in_array($status, ['active', 'draft', 'archived'], true)) {
            throw new InvalidArgumentException('Le statut de catégorie est invalide.');
        }

        $rawParentId = $data['parent_id'] ?? null;
        $parentId = $rawParentId === null || $rawParentId === ''
            ? null
            : filter_var($rawParentId, FILTER_VALIDATE_INT);
        if ($parentId === false || $parentId === 0) {
            throw new InvalidArgumentException('La catégorie parente est invalide.');
        }
        if ($parentId !== null && $parentId > 0) {
            if ($id !== null && ($parentId === $id || $this->hasAncestor($parentId, $id))) {
                throw new InvalidArgumentException('Une catégorie ne peut pas être son propre parent ou un descendant.');
            }
            if (QuoteCategory::find($parentId) === null) {
                throw new InvalidArgumentException('La catégorie parente demandée est introuvable.');
            }
        }

        $slug = $this->slug((string) ($data['slug'] ?? $name));
        $existingSlug = QuoteCategory::query()->where('slug', '=', $slug)->first();
        if ($existingSlug !== null && (int) $existingSlug->getAttribute('id') !== $id) {
            $slug .= '-' . ($id ?? bin2hex(random_bytes(3)));
        }
        $attributes = [
            'name' => $name,
            'slug' => $slug,
            'description' => $description !== '' ? $description : null,
            'status' => $status,
            'parent_id' => $parentId > 0 ? $parentId : null,
            'sort_order' => max(0, (int) ($data['sort_order'] ?? 0)),
        ];

        if ($id !== null) {
            $category = QuoteCategory::find($id);
            if ($category === null) {
                throw new InvalidArgumentException('La catégorie demandée est introuvable.');
            }
            $category->update($attributes);
            return $category;
        }

        return QuoteCategory::create($attributes);
    }

    /** @param array<string, mixed> $data @param list<array<string, mixed>> $options */
    public function saveItem(array $data, array $options, ?int $id = null): QuoteCatalogItem
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '' || strlen($name) > 190) {
            throw new InvalidArgumentException('Le nom de l’offre est obligatoire et limité à 190 caractères.');
        }
        $type = (string) ($data['item_type'] ?? '');
        if (!in_array($type, ['product', 'service', 'bundle'], true)) {
            throw new InvalidArgumentException('Le type d’offre est invalide.');
        }
        $priceMode = (string) ($data['price_mode'] ?? 'quote');
        if (!in_array($priceMode, ['fixed', 'quote'], true)) {
            throw new InvalidArgumentException('Le mode de tarification est invalide.');
        }
        $price = null;
        if ($priceMode === 'fixed') {
            $price = filter_var($data['indicative_price'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($price === false || !is_finite((float) $price) || $price < 0) {
                throw new InvalidArgumentException('Le prix indicatif doit être un nombre positif ou nul.');
            }
        }
        $currency = strtoupper(trim((string) ($data['currency'] ?? 'MAD')));
        if (!preg_match('/^[A-Z]{3}$/D', $currency)) {
            throw new InvalidArgumentException('La devise doit contenir trois lettres.');
        }
        $status = (string) ($data['status'] ?? 'draft');
        if (!in_array($status, ['active', 'draft', 'archived'], true)) {
            throw new InvalidArgumentException('Le statut de l’offre est invalide.');
        }
        $description = trim((string) ($data['description'] ?? ''));
        $shortDescription = trim((string) ($data['short_description'] ?? ''));
        if (strlen($description) > 20000 || strlen($shortDescription) > 500) {
            throw new InvalidArgumentException('La description de l’offre dépasse la longueur autorisée.');
        }

        $rawCategoryId = $data['category_id'] ?? null;
        $categoryId = $rawCategoryId === null || $rawCategoryId === ''
            ? null
            : filter_var($rawCategoryId, FILTER_VALIDATE_INT);
        if ($categoryId === false || $categoryId === 0) {
            throw new InvalidArgumentException('La catégorie de l’offre est invalide.');
        }
        if ($categoryId !== null && $categoryId > 0 && QuoteCategory::find($categoryId) === null) {
            throw new InvalidArgumentException('La catégorie sélectionnée est introuvable.');
        }
        $imageUrl = $this->validateImageUrl(trim((string) ($data['image_url'] ?? '')));
        $reference = trim((string) ($data['reference'] ?? ''));
        if (strlen($reference) > 190) {
            throw new InvalidArgumentException('La référence est limitée à 190 caractères.');
        }

        $slug = $this->slug((string) ($data['slug'] ?? $name));
        $existingSlug = QuoteCatalogItem::query()->where('slug', '=', $slug)->first();
        if ($existingSlug !== null && (int) $existingSlug->getAttribute('id') !== $id) {
            $slug .= '-' . ($id ?? bin2hex(random_bytes(3)));
        }

        return $this->connection->transaction(function () use (
            $id,
            $name,
            $type,
            $priceMode,
            $price,
            $currency,
            $status,
            $description,
            $shortDescription,
            $categoryId,
            $imageUrl,
            $reference,
            $slug,
            $options,
            $data
        ): QuoteCatalogItem {
            $attributes = [
                'category_id' => $categoryId > 0 ? $categoryId : null,
                'item_type' => $type,
                'name' => $name,
                'slug' => $slug,
                'reference' => $reference !== '' ? $reference : null,
                'short_description' => $shortDescription !== '' ? $shortDescription : null,
                'description' => $description !== '' ? $description : null,
                'image_url' => $imageUrl,
                'price_mode' => $priceMode,
                'indicative_price' => $price === null ? null : number_format((float) $price, 2, '.', ''),
                'currency' => $currency,
                'status' => $status,
                'sort_order' => max(0, (int) ($data['sort_order'] ?? 0)),
            ];

            if ($id !== null) {
                $item = QuoteCatalogItem::find($id);
                if ($item === null) {
                    throw new InvalidArgumentException('L’offre demandée est introuvable.');
                }
                $item->update($attributes);
            } else {
                $item = QuoteCatalogItem::create($attributes);
            }

            $this->replaceOptions((int) $item->getAttribute('id'), $options);
            return $item;
        });
    }

    /** @param list<array<string, mixed>> $options */
    private function replaceOptions(int $itemId, array $options): void
    {
        if (count($options) > 100) {
            throw new InvalidArgumentException('Une offre ne peut pas contenir plus de 100 options.');
        }
        $normalized = [];
        $seen = [];
        foreach ($options as $position => $option) {
            if (!is_array($option)) {
                throw new InvalidArgumentException('Une option est invalide.');
            }
            $group = trim((string) ($option['group_name'] ?? ''));
            $label = trim((string) ($option['label'] ?? ''));
            $impact = filter_var($option['price_impact'] ?? 0, FILTER_VALIDATE_FLOAT);
            if ($group === '' || strlen($group) > 120 || $label === '' || strlen($label) > 190
                || $impact === false || !is_finite((float) $impact)) {
                throw new InvalidArgumentException('Chaque option doit avoir un groupe, un libellé et un impact tarifaire valide.');
            }
            $identity = strtolower($group . "\0" . $label);
            if (isset($seen[$identity])) {
                throw new InvalidArgumentException('Une option ne peut pas être répétée dans le même groupe.');
            }
            $seen[$identity] = true;
            $normalized[] = [
                'group_name' => $group,
                'label' => $label,
                'price_impact' => number_format((float) $impact, 2, '.', ''),
                'is_required' => filter_var($option['is_required'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'is_active' => filter_var($option['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'position' => $position,
            ];
        }

        QuoteItemOption::query()->where('catalog_item_id', '=', $itemId)->delete();
        foreach ($normalized as $option) {
            QuoteItemOption::create(['catalog_item_id' => $itemId] + $option);
        }
    }

    private function hasAncestor(int $categoryId, int $descendantId): bool
    {
        $visited = [];
        $current = QuoteCategory::find($categoryId);
        while ($current !== null) {
            $id = (int) $current->getAttribute('id');
            if ($id === $descendantId) {
                return true;
            }
            if (isset($visited[$id])) {
                return true;
            }
            $visited[$id] = true;
            $parentId = (int) ($current->getAttribute('parent_id') ?? 0);
            $current = $parentId > 0 ? QuoteCategory::find($parentId) : null;
        }
        return false;
    }

    private function slug(string $value): string
    {
        if (function_exists('iconv')) {
            $transliterated = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
            if (is_string($transliterated)) {
                $value = $transliterated;
            }
        }
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $value) ?? '', '-'));
        return $slug !== '' ? substr($slug, 0, 210) : 'offre-' . bin2hex(random_bytes(4));
    }

    private function validateImageUrl(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        if (strlen($value) > 1000) {
            throw new InvalidArgumentException('L’adresse de l’image est trop longue.');
        }
        if (str_starts_with($value, '/') && !str_starts_with($value, '//') && !str_contains($value, '..')) {
            return $value;
        }
        $parts = parse_url($value);
        if (!is_array($parts) || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['https', 'http'], true)
            || !isset($parts['host'])) {
            throw new InvalidArgumentException('L’image doit utiliser une URL HTTP(S) ou un chemin local valide.');
        }
        return $value;
    }
}
