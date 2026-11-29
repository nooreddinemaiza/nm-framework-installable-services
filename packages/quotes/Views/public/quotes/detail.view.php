@extends('layouts.app')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$t = static fn(string $key): string => app()->get(\NM\Services\Quotes\Quotes\QuoteTranslator::class)->get('quotes.' . $key);
$item = is_array($quote_item ?? null) ? $quote_item : [];
$options = is_array($item['options'] ?? null) ? $item['options'] : [];
$groups = [];
foreach ($options as $option) {
    $groups[(string) ($option['group_name'] ?? '')][] = $option;
}
?>
@title((string) ($item['name'] ?? $t('catalog.title')))
@meta('csrf_token', $csrf_token ?? "")
@section('content')
@include('partials.site-nav', ['active' => 'shop'])
@cdn('scripts', '/dashboard/service-assets/quotes/quote-storefront.js')
<main class="min-h-screen bg-[#cfe8dc] px-4 py-8 text-[#10302c] dark:bg-[#0c1c1a] dark:text-[#cfe8dc]">
    <div class="mx-auto max-w-6xl">
        <a class="font-bold underline underline-offset-4" href="/quotes/catalog">← <?= $escape($t('detail.back')) ?></a>
        <div class="mt-6 grid gap-8 rounded-xl border-2 border-[#10302c] bg-white p-5 shadow-[0_6px_0_#10302c] dark:bg-[#143632] sm:p-8 lg:grid-cols-2">
            <div class="overflow-hidden rounded-lg bg-[#10302c]">
                <?php if (is_string($item['image_url'] ?? null) && $item['image_url'] !== ''): ?>
                    <img class="h-full min-h-72 w-full object-cover" src="<?= $escape($item['image_url']) ?>" alt="<?= $escape($item['name'] ?? '') ?>">
                <?php else: ?>
                    <div class="grid min-h-72 place-items-center text-8xl font-black text-[#ff7a1a]" aria-hidden="true"><?= $escape(strtoupper(substr((string) ($item['item_type'] ?? 'O'), 0, 1))) ?></div>
                <?php endif; ?>
            </div>
            <section>
                <p class="text-xs font-black uppercase tracking-[0.2em] text-orange-700"><?= $escape($t('catalog.' . (string) ($item['item_type'] ?? 'product'))) ?></p>
                <h1 class="mt-3 text-4xl font-black"><?= $escape($item['name'] ?? '') ?></h1>
                <p class="mt-4 whitespace-pre-line text-base leading-7"><?= $escape($item['description'] ?? $item['short_description'] ?? '') ?></p>
                <p class="mt-5 text-lg font-black">
                    <?= $escape($t('detail.price')) ?>:
                    <?php if (($item['price_mode'] ?? '') === 'fixed' && $item['indicative_price'] !== null): ?>
                        <?= $escape(number_format((float) $item['indicative_price'], 2, ',', ' ')) ?> <?= $escape($item['currency'] ?? 'MAD') ?>
                    <?php else: ?>
                        <?= $escape($t('catalog.on_request')) ?>
                    <?php endif; ?>
                </p>
                <form data-quote-detail-form action="/quotes/cart/add" method="post" class="mt-6 space-y-5">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token ?? '') ?>">
                    <input type="hidden" name="catalog_item_id" value="<?= (int) ($item['id'] ?? 0) ?>">
                    <?php if ($groups !== []): ?>
                        <fieldset class="space-y-3">
                            <legend class="text-lg font-black"><?= $escape($t('detail.options')) ?></legend>
                            <?php foreach ($groups as $index => $groupOptions): ?>
                                <?php $required = count(array_filter($groupOptions, static fn(array $option): bool => (bool) ($option['is_required'] ?? false))) > 0; ?>
                                <fieldset class="rounded-lg border border-[#10302c]/30 p-4">
                                    <legend class="px-1 text-sm font-bold"><?= $escape($groupOptions[0]['group_name'] ?? '') ?><?= $required ? ' *' : '' ?></legend>
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        <?php foreach ($groupOptions as $optionIndex => $option): ?>
                                            <label class="flex cursor-pointer items-start gap-2 rounded-md border border-[#10302c]/20 p-3">
                                                <input type="radio" name="option-group-<?= (int) $index ?>" value="<?= (int) $option['id'] ?>" data-quote-option<?= $required && $optionIndex === 0 ? ' required' : '' ?>>
                                                <span class="text-sm font-semibold"><?= $escape($option['label']) ?>
                                                    <?php if ((float) ($option['price_impact'] ?? 0) !== 0.0): ?><span class="block text-xs text-slate-600"><?= $escape(sprintf('%+.2f', (float) $option['price_impact'])) ?> <?= $escape($item['currency'] ?? 'MAD') ?></span><?php endif; ?>
                                                </span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </fieldset>
                            <?php endforeach; ?>
                        </fieldset>
                    <?php endif; ?>
                    <div class="flex flex-wrap items-end gap-3">
                        <label class="grid gap-1 text-sm font-bold">
                            <span><?= $escape($t('detail.quantity')) ?></span>
                            <input class="min-h-11 w-32 rounded-md border-2 border-[#10302c] px-3 text-[#10302c]" type="number" name="quantity" min="0.000001" step="0.000001" value="1" required>
                        </label>
                        <button class="min-h-11 rounded-md bg-[#ff7a1a] px-5 font-black text-[#10302c] shadow-[0_4px_0_#10302c] transition hover:-translate-y-0.5" type="submit"><?= $escape($t('detail.add')) ?></button>
                    </div>
                    <p data-quote-detail-status class="min-h-5 text-sm font-semibold" role="status" aria-live="polite"></p>
                </form>
            </section>
        </div>
    </div>
</main>
@endsection
