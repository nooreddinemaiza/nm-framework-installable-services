@extends('layouts.app')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$t = static fn(string $key, array $replace = []): string => app()->get(\NM\Services\Quotes\Quotes\QuoteTranslator::class)->get('quotes.' . $key, $replace);
$items = is_array($quote_catalog ?? null) ? $quote_catalog : [];
$filters = is_array($quote_filters ?? null) ? $quote_filters : [];
$meta = is_array($quote_catalog_meta ?? null) ? $quote_catalog_meta : ['page' => 1, 'pages' => 1, 'total' => 0];
$categories = is_array($quote_categories ?? null) ? $quote_categories : [];
$query = static function (array $changes = []) use ($filters): string {
    $values = [
        'q' => (string) ($filters['term'] ?? ''),
        'type' => (string) ($filters['type'] ?? 'all'),
        'category_id' => (int) ($filters['category_id'] ?? 0),
        'sort' => (string) ($filters['sort'] ?? 'relevance'),
        'page' => (int) ($filters['page'] ?? 1),
    ];
    foreach ($changes as $key => $value) {
        $values[$key] = $value;
    }
    return '/quotes/catalog?' . http_build_query(array_filter($values, static fn(mixed $value): bool => $value !== '' && $value !== 'all' && $value !== 0 && $value !== 1));
};
$typeLabel = static fn(string $type): string => $t('catalog.' . $type);
?>
@title($t('catalog.title'))
@description($t('catalog.intro'))
@section('content')
@script('js', 'quote-storefront.js')
@include('partials.site-nav', ['active' => 'shop'])
<main class="min-h-screen bg-[#cfe8dc] text-[#10302c] dark:bg-[#0c1c1a] dark:text-[#cfe8dc]">
    <div class="mx-auto max-w-7xl px-4 pb-20 pt-8 sm:px-6 lg:px-8">
        <header class="relative overflow-hidden rounded-xl bg-[#10302c] px-6 py-10 text-[#cfe8dc] shadow-[0_8px_0_#0c1c1a] sm:px-10">
            <div class="absolute -right-10 -top-20 size-64 rounded-full border-[36px] border-[#ff7a1a]/25" aria-hidden="true"></div>
            <div class="relative flex flex-wrap items-end justify-between gap-6">
                <div class="max-w-3xl">
                    <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#ffb276]"><?= $escape($t('catalog.title')) ?></p>
                    <h1 class="mt-3 text-4xl font-black tracking-tight sm:text-6xl"><?= $escape($t('catalog.title')) ?></h1>
                    <p class="mt-4 max-w-2xl text-base text-[#cfe8dc]/80"><?= $escape($t('catalog.intro')) ?></p>
                </div>
                <a class="inline-flex min-h-11 items-center rounded-md bg-[#ff7a1a] px-5 font-bold text-[#10302c] shadow-[0_4px_0_#0c1c1a] transition hover:-translate-y-0.5"
                   href="/quotes/cart"><?= $escape($t('catalog.cart')) ?> <span class="ml-2 rounded-full bg-[#10302c] px-2 py-0.5 text-xs text-white"><?= (int) ($quote_cart_count ?? 0) ?></span></a>
            </div>
        </header>

        <form action="/quotes/catalog" method="get" class="mt-8 grid gap-3 rounded-xl border-2 border-[#10302c] bg-white p-4 shadow-[0_5px_0_#10302c] dark:bg-[#143632] sm:grid-cols-2 lg:grid-cols-5">
            <label class="grid gap-1 text-xs font-bold uppercase tracking-wide">
                <span><?= $escape($t('catalog.search')) ?></span>
                <input class="min-h-11 rounded-md border-2 border-[#10302c] bg-white px-3 text-sm font-medium normal-case dark:bg-[#cfe8dc] dark:text-[#10302c]" type="search" name="q" value="<?= $escape($filters['term'] ?? '') ?>" placeholder="<?= $escape($t('catalog.search_placeholder')) ?>">
            </label>
            <label class="grid gap-1 text-xs font-bold uppercase tracking-wide">
                <span><?= $escape($t('catalog.type')) ?></span>
                <select class="min-h-11 rounded-md border-2 border-[#10302c] bg-white px-3 text-sm font-medium normal-case dark:bg-[#cfe8dc] dark:text-[#10302c]" name="type">
                    <?php foreach (['all' => $t('catalog.all_types'), 'product' => $t('catalog.product'), 'service' => $t('catalog.service'), 'bundle' => $t('catalog.bundle')] as $value => $label): ?>
                        <option value="<?= $escape($value) ?>"<?= ($filters['type'] ?? 'all') === $value ? ' selected' : '' ?>><?= $escape($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="grid gap-1 text-xs font-bold uppercase tracking-wide">
                <span><?= $escape($t('catalog.category')) ?></span>
                <select class="min-h-11 rounded-md border-2 border-[#10302c] bg-white px-3 text-sm font-medium normal-case dark:bg-[#cfe8dc] dark:text-[#10302c]" name="category_id">
                    <option value=""><?= $escape($t('catalog.all_categories')) ?></option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int) $category['id'] ?>"<?= (int) ($filters['category_id'] ?? 0) === (int) $category['id'] ? ' selected' : '' ?>><?= $escape($category['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="grid gap-1 text-xs font-bold uppercase tracking-wide">
                <span><?= $escape($t('catalog.sort')) ?></span>
                <select class="min-h-11 rounded-md border-2 border-[#10302c] bg-white px-3 text-sm font-medium normal-case dark:bg-[#cfe8dc] dark:text-[#10302c]" name="sort">
                    <?php foreach (['relevance' => $t('catalog.relevance'), 'price_asc' => $t('catalog.price_asc'), 'price_desc' => $t('catalog.price_desc'), 'name_asc' => $t('catalog.name_asc')] as $value => $label): ?>
                        <option value="<?= $escape($value) ?>"<?= ($filters['sort'] ?? 'relevance') === $value ? ' selected' : '' ?>><?= $escape($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit" class="self-end min-h-11 rounded-md bg-[#10302c] px-5 font-bold text-white transition hover:bg-[#17443e]"><?= $escape($t('catalog.search')) ?></button>
        </form>

        <div class="mt-8 flex items-center justify-between gap-4">
            <p class="text-sm font-bold uppercase tracking-wide"><?= $escape($t('catalog.results')) ?> · <?= (int) ($meta['total'] ?? 0) ?></p>
            <p class="text-sm font-semibold"><?= (int) ($meta['page'] ?? 1) ?> / <?= (int) ($meta['pages'] ?? 1) ?></p>
        </div>
        <?php if ($items === []): ?>
            <div class="mt-4 rounded-xl border-2 border-dashed border-[#10302c]/40 bg-white/70 px-6 py-16 text-center text-lg font-bold dark:bg-[#143632]"><?= $escape($t('catalog.empty')) ?></div>
        <?php else: ?>
            <div class="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <?php foreach ($items as $item): ?>
                    <article class="group overflow-hidden rounded-xl border-2 border-[#10302c] bg-white shadow-[0_5px_0_#10302c] transition hover:-translate-y-1 dark:bg-[#143632]">
                        <?php if (is_string($item['image_url'] ?? null) && $item['image_url'] !== ''): ?>
                            <img class="h-52 w-full object-cover" src="<?= $escape($item['image_url']) ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <div class="flex h-52 items-end bg-[#10302c] p-5 text-5xl font-black text-[#ff7a1a]" aria-hidden="true"><?= $escape(strtoupper(substr((string) ($item['item_type'] ?? 'O'), 0, 1))) ?></div>
                        <?php endif; ?>
                        <div class="p-5">
                            <div class="flex items-center justify-between gap-3">
                                <span class="rounded-full bg-[#cfe8dc] px-3 py-1 text-xs font-black uppercase tracking-wide"><?= $escape($typeLabel((string) $item['item_type'])) ?></span>
                                <?php if (($item['price_mode'] ?? '') === 'fixed' && $item['indicative_price'] !== null): ?>
                                    <span class="text-sm font-black"><?= $escape($t('catalog.from')) ?> <?= $escape(number_format((float) $item['indicative_price'], 2, ',', ' ')) ?> <?= $escape($item['currency'] ?? 'MAD') ?></span>
                                <?php else: ?>
                                    <span class="text-sm font-black"><?= $escape($t('catalog.on_request')) ?></span>
                                <?php endif; ?>
                            </div>
                            <h2 class="mt-4 text-2xl font-black"><?= $escape($item['name']) ?></h2>
                            <p class="mt-2 min-h-12 text-sm text-slate-600 dark:text-[#cfe8dc]/75"><?= $escape($item['short_description'] ?? '') ?></p>
                            <a class="mt-5 inline-flex min-h-10 items-center rounded-md border-2 border-[#10302c] px-4 text-sm font-bold transition group-hover:bg-[#10302c] group-hover:text-white dark:border-[#cfe8dc]"
                               href="/quotes/catalog/<?= rawurlencode((string) $item['slug']) ?>"><?= $escape($t('catalog.details')) ?></a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ((int) ($meta['pages'] ?? 1) > 1): ?>
            <nav class="mt-8 flex justify-between" aria-label="Pagination">
                <?php if ((int) $meta['page'] > 1): ?><a class="rounded-md border-2 border-[#10302c] bg-white px-4 py-2 font-bold dark:bg-[#143632]" href="<?= $escape($query(['page' => (int) $meta['page'] - 1])) ?>"><?= $escape($t('catalog.previous')) ?></a><?php else: ?><span></span><?php endif; ?>
                <?php if ((int) $meta['page'] < (int) $meta['pages']): ?><a class="rounded-md border-2 border-[#10302c] bg-white px-4 py-2 font-bold dark:bg-[#143632]" href="<?= $escape($query(['page' => (int) $meta['page'] + 1])) ?>"><?= $escape($t('catalog.next')) ?></a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </div>
</main>
@endsection
