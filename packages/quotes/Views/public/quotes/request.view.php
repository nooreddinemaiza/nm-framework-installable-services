@extends('layouts.app')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$t = static fn(string $key): string => app()->get(\NM\Services\Quotes\Quotes\QuoteTranslator::class)->get('quotes.' . $key);
$cart = is_array($quote_cart ?? null) ? $quote_cart : [];
?>
@title($t('request.title'))
@meta('csrf_token', $csrf_token ?? "")
@section('content')
@include('partials.site-nav', ['active' => 'shop'])
@cdn('scripts', '/dashboard/service-assets/quotes/quote-storefront.js')
<main class="min-h-screen bg-[#cfe8dc] px-4 py-8 text-[#10302c] dark:bg-[#0c1c1a] dark:text-[#cfe8dc]">
    <div class="mx-auto grid max-w-6xl gap-8 lg:grid-cols-[1.3fr_0.7fr]">
        <section class="rounded-xl border-2 border-[#10302c] bg-white p-5 shadow-[0_6px_0_#10302c] dark:bg-[#143632] sm:p-8">
            <h1 class="text-4xl font-black"><?= $escape($t('request.title')) ?></h1>
            <p class="mt-2 text-slate-700 dark:text-[#cfe8dc]/75"><?= $escape($t('request.intro')) ?></p>
            <form data-quote-request-form action="/api/quotes/submit" method="post" enctype="multipart/form-data" class="mt-6 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token ?? '') ?>">
                <input type="hidden" name="source" value="catalog">
                <div class="grid gap-4 sm:grid-cols-2">
                    <?php foreach ([
                        'customer_name' => [$t('request.name'), 'text', true, 'name'],
                        'customer_email' => [$t('request.email'), 'email', true, 'email'],
                        'customer_phone' => [$t('request.phone'), 'tel', (bool) ($quote_require_phone ?? false), 'tel'],
                        'customer_company' => [$t('request.company'), 'text', false, 'organization'],
                    ] as $field => [$label, $type, $required, $autocomplete]): ?>
                        <label class="grid gap-1 text-sm font-bold">
                            <span><?= $escape($label) ?><?= $required ? ' *' : '' ?></span>
                            <input class="min-h-11 rounded-md border-2 border-[#10302c] bg-white px-3 font-medium text-[#10302c]" name="<?= $escape($field) ?>" type="<?= $escape($type) ?>" maxlength="<?= $field === 'customer_phone' ? 40 : 190 ?>" autocomplete="<?= $escape($autocomplete) ?>"<?= $required ? ' required' : '' ?>>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="grid gap-1 text-sm font-bold">
                        <span><?= $escape($t('request.desired_date')) ?></span>
                        <input class="min-h-11 rounded-md border-2 border-[#10302c] px-3 text-[#10302c]" name="desired_date" type="date">
                    </label>
                    <label class="grid gap-1 text-sm font-bold">
                        <span><?= $escape($t('request.budget')) ?></span>
                        <input class="min-h-11 rounded-md border-2 border-[#10302c] px-3 text-[#10302c]" name="customer_budget" type="number" min="0" step="0.01">
                    </label>
                </div>
                <label class="grid gap-1 text-sm font-bold">
                    <span><?= $escape($t('request.message')) ?></span>
                    <textarea class="rounded-md border-2 border-[#10302c] px-3 py-2 font-medium text-[#10302c]" name="customer_note" maxlength="5000" rows="5"></textarea>
                </label>
                <label class="grid gap-1 text-sm font-bold">
                    <span><?= $escape($t('request.attachments')) ?></span>
                    <input class="rounded-md border-2 border-[#10302c] p-2 text-sm" name="attachments[]" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" multiple>
                </label>
                <p class="text-xs text-slate-600 dark:text-[#cfe8dc]/70"><?= $escape($t('request.notification')) ?></p>
                <p data-request-feedback class="min-h-6 text-sm font-bold" role="status" aria-live="polite"></p>
                <button class="min-h-12 rounded-md bg-[#ff7a1a] px-6 font-black text-[#10302c] shadow-[0_4px_0_#10302c] disabled:opacity-50" type="submit"><?= $escape($t('request.submit')) ?></button>
            </form>
        </section>
        <aside class="h-fit rounded-xl border-2 border-[#10302c] bg-[#10302c] p-5 text-[#cfe8dc] shadow-[0_6px_0_#0c1c1a] sm:p-7">
            <h2 class="text-xl font-black"><?= $escape($t('cart.title')) ?></h2>
            <ul class="mt-4 space-y-3">
                <?php foreach ($cart as $line): ?>
                    <li class="border-b border-[#cfe8dc]/20 pb-3">
                        <p class="font-bold"><?= $escape($line['name'] ?? '') ?> <span class="text-[#ffb276]">× <?= $escape($line['quantity'] ?? 1) ?></span></p>
                        <?php foreach (($line['selected_options'] ?? []) as $option): ?><p class="text-xs text-[#cfe8dc]/70"><?= $escape($option['group'] ?? '') ?>: <?= $escape($option['label'] ?? '') ?></p><?php endforeach; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <a class="mt-5 inline-flex font-bold underline underline-offset-4" href="/quotes/cart"><?= $escape($t('cart.title')) ?></a>
        </aside>
    </div>
</main>
@endsection
