@extends('layouts.app')
@title(($error_title ?? 'Erreur') . ' | ' . app()->config('app.name'))
@meta('robots', 'noindex,nofollow')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars(
    (string) $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
?>
@section('content')
@include('partials.site-nav')
<main class="min-h-screen px-4 py-12 sm:px-6 lg:px-8">
    <section class="mx-auto max-w-[65ch] border border-[#deded8] p-6 dark:border-[#34342f] sm:p-10" role="alert">
        <p class="text-sm font-semibold text-[#a8321a] dark:text-[#f08a62]">Demande de devis</p>
        <h1 class="mt-3 text-3xl"><?= $escape($error_title ?? 'Une erreur est survenue') ?></h1>
        <p class="mt-4 leading-7"><?= $escape($error_message ?? '') ?></p>
        <a class="mt-8 inline-flex min-h-11 items-center rounded border border-current px-5 font-semibold"
            href="<?= $escape($return_url ?? '/quotes/catalog') ?>">
            <?= $escape($return_label ?? 'Retour') ?>
        </a>
    </section>
</main>
@endsection
