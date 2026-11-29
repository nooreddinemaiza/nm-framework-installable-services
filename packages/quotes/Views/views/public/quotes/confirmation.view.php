@extends('layouts.app')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$translator = app()->get(\NM\Services\Quotes\Quotes\QuoteTranslator::class);
?>
@title($translator->get('quotes.confirmation.title'))
@section('content')
@include('partials.site-nav', ['active' => 'shop'])
<main class="grid min-h-[70vh] place-items-center bg-[#cfe8dc] px-4 py-12 text-[#10302c] dark:bg-[#0c1c1a] dark:text-[#cfe8dc]">
    <section class="w-full max-w-2xl rounded-xl border-2 border-[#10302c] bg-white p-8 text-center shadow-[0_7px_0_#10302c] dark:bg-[#143632] sm:p-12">
        <p class="text-xs font-black uppercase tracking-[0.2em] text-orange-700">Service Devis</p>
        <h1 class="mt-3 text-4xl font-black"><?= $escape($translator->get('quotes.confirmation.title')) ?></h1>
        <p class="mt-4 text-lg"><?= $escape($translator->get('quotes.confirmation.message', ['name' => (string) ($quote_customer_name ?? '')])) ?></p>
        <p class="mt-6 text-sm font-bold uppercase tracking-wide"><?= $escape($translator->get('quotes.confirmation.reference')) ?></p>
        <p class="mt-1 font-mono text-2xl font-black"><?= $escape($quote_reference ?? '') ?></p>
        <a class="mt-8 inline-flex min-h-11 items-center rounded-md bg-[#10302c] px-5 font-bold text-white" href="/quotes/catalog"><?= $escape($translator->get('quotes.confirmation.continue')) ?></a>
    </section>
</main>
@endsection
