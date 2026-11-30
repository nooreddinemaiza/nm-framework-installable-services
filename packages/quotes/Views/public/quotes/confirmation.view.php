@extends('layouts.app')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$translator = app()->get(\NM\Services\Quotes\Quotes\QuoteTranslator::class);
?>
@title($translator->get('quotes.confirmation.title'))
@meta('referrer', 'no-referrer')
@section('content')
@include('partials.site-nav', ['active' => 'shop'])
<main class="grid min-h-[70vh] place-items-center bg-[#cfe8dc] px-4 py-12 text-[#10302c] dark:bg-[#0c1c1a] dark:text-[#cfe8dc]">
    <section class="w-full max-w-2xl rounded-xl border-2 border-[#10302c] bg-white p-8 text-center shadow-[0_7px_0_#10302c] dark:bg-[#143632] sm:p-12">
        <p class="text-xs font-black uppercase tracking-[0.2em] text-orange-700">Service Devis</p>
        <h1 class="mt-3 text-4xl font-black"><?= $escape($translator->get('quotes.confirmation.title')) ?></h1>
        <p class="mt-4 text-lg"><?= $escape($translator->get('quotes.confirmation.message', ['name' => (string) ($quote_customer_name ?? '')])) ?></p>
        <p class="mt-6 text-sm font-bold uppercase tracking-wide"><?= $escape($translator->get('quotes.confirmation.reference')) ?></p>
        <p class="mt-1 font-mono text-2xl font-black"><?= $escape($quote_reference ?? '') ?></p>
        <?php if (is_string($quote_verification_url ?? null) && $quote_verification_url !== ''): ?>
            <div class="mt-8 rounded-xl border border-[#d6e0d6] bg-[#f1f5ee] p-5 text-left dark:border-[#426158] dark:bg-[#102a25]">
                <p class="text-xs font-black uppercase tracking-[0.16em] text-orange-800 dark:text-orange-300">Votre espace client</p>
                <p class="mt-2 text-sm text-[#52645a] dark:text-[#c1d0c3]">Consultez l’état de votre demande et retrouvez les propositions qui vous seront envoyées.</p>
                <a class="mt-4 inline-flex min-h-11 items-center justify-center rounded-lg bg-[#10302c] px-5 font-bold text-white transition hover:bg-[#17443e] focus:outline-none focus:ring-2 focus:ring-orange-500 focus:ring-offset-2 dark:bg-[#ff7a1a] dark:text-[#10302c]" href="<?= $escape($quote_verification_url) ?>">Consulter mon devis</a>
            </div>
        <?php endif; ?>
        <a class="mt-5 inline-flex min-h-11 items-center rounded-md border border-[#10302c] px-5 font-bold text-[#10302c] transition hover:bg-[#e9eee7] dark:border-[#cfe8dc] dark:text-[#cfe8dc] dark:hover:bg-[#1b3d37]" href="/quotes/catalog"><?= $escape($translator->get('quotes.confirmation.continue')) ?></a>
    </section>
</main>
@endsection
