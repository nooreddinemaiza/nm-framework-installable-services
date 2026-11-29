@extends('layouts.app')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$t = static fn(string $key): string => app()->get(\NM\Services\Quotes\Quotes\QuoteTranslator::class)->get('quotes.' . $key);
$cart = is_array($quote_cart ?? null) ? $quote_cart : [];
$hasUnavailable = (bool) array_filter($cart, static fn(array $line): bool => (bool) ($line['unavailable'] ?? false));
?>
@title($t('cart.title'))
@meta('csrf_token', $csrf_token ?? "")
@section('content')
@include('partials.site-nav', ['active' => 'shop'])
@cdn('scripts', '/dashboard/service-assets/quotes/quote-storefront.js')
<main class="min-h-screen bg-[#cfe8dc] px-4 py-8 text-[#10302c] dark:bg-[#0c1c1a] dark:text-[#cfe8dc]">
    <div class="mx-auto max-w-5xl">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-4xl font-black"><?= $escape($t('cart.title')) ?></h1>
                <p class="mt-2 text-slate-700 dark:text-[#cfe8dc]/75"><?= $escape($t('cart.intro')) ?></p>
            </div>
            <a class="font-bold underline underline-offset-4" href="/quotes/catalog"><?= $escape($t('cart.continue')) ?></a>
        </header>
        <section data-quote-cart data-csrf="<?= $escape($csrf_token ?? '') ?>" data-empty-message="<?= $escape($t('cart.empty')) ?>" class="mt-7 space-y-3">
            <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token ?? '') ?>">
            <?php if ($cart === []): ?>
                <p data-cart-empty class="rounded-xl border-2 border-dashed border-[#10302c]/40 bg-white p-10 text-center text-lg font-bold dark:bg-[#143632]"><?= $escape($t('cart.empty')) ?></p>
            <?php endif; ?>
            <?php foreach ($cart as $line): ?>
                <article data-cart-line="<?= $escape($line['line_id'] ?? '') ?>" class="flex flex-wrap items-center gap-4 rounded-xl border-2 border-[#10302c] bg-white p-4 shadow-[0_4px_0_#10302c] dark:bg-[#143632]">
                    <div class="min-w-0 flex-1">
                        <p class="text-lg font-black"><?= $escape($line['name'] ?? '') ?></p>
                        <?php foreach (($line['selected_options'] ?? []) as $option): ?>
                            <p class="text-sm text-slate-600 dark:text-[#cfe8dc]/70"><?= $escape($option['group'] ?? '') ?>: <?= $escape($option['label'] ?? '') ?></p>
                        <?php endforeach; ?>
                        <?php if (($line['unavailable'] ?? false) === true): ?><p class="mt-1 text-sm font-bold text-red-700"><?= $escape($t('cart.unavailable')) ?></p><?php endif; ?>
                    </div>
                    <label class="grid gap-1 text-xs font-bold uppercase tracking-wide">
                        <span><?= $escape($t('cart.quantity')) ?></span>
                        <input data-cart-quantity class="w-28 rounded-md border-2 border-[#10302c] px-2 py-2 text-sm text-[#10302c]" type="number" min="0.000001" step="0.000001" value="<?= $escape($line['quantity'] ?? 1) ?>"<?= ($line['unavailable'] ?? false) ? ' disabled' : '' ?>>
                    </label>
                    <p data-cart-price class="w-36 text-right font-black"><?= $escape(number_format((float) ($line['unit_price'] ?? 0), 2, ',', ' ')) ?> <?= $escape($line['currency'] ?? 'MAD') ?></p>
                    <button data-cart-remove type="button" class="rounded-md border border-red-700 px-3 py-2 text-sm font-bold text-red-700"><?= $escape($t('cart.remove')) ?></button>
                </article>
            <?php endforeach; ?>
        </section>
        <p data-cart-feedback class="mt-3 min-h-6 text-sm font-semibold" role="status" aria-live="polite"></p>
        <div class="mt-6 flex justify-end">
            <a data-cart-checkout href="/quotes/request" class="inline-flex min-h-12 items-center rounded-md bg-[#10302c] px-6 font-black text-white shadow-[0_4px_0_#0c1c1a]<?= ($cart === [] || $hasUnavailable) ? ' pointer-events-none opacity-40' : '' ?>"<?= ($cart === [] || $hasUnavailable) ? ' aria-disabled="true" tabindex="-1"' : '' ?>><?= $escape($t('cart.checkout')) ?></a>
        </div>
    </div>
</main>
@endsection
