@extends('layouts.app')
<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$quote = is_array($quote_verification ?? null) ? $quote_verification : [];
$items = is_array($quote_items ?? null) ? $quote_items : [];
$responses = is_array($quote_responses ?? null) ? $quote_responses : [];
$token = (string) ($quote_access_token ?? '');
$statusLabels = [
    'new' => 'Nouvelle demande',
    'in_progress' => 'En préparation',
    'sent' => 'Proposition envoyée',
    'accepted' => 'Proposition acceptée',
    'rejected' => 'Demande refusée',
    'archived' => 'Archivée',
    'converted' => 'Convertie',
];
$responseLabels = [
    'sent' => 'À valider',
    'accepted' => 'Acceptée',
    'rejected' => 'Refusée',
];
$formatMoney = static fn(mixed $value, string $currency): string =>
    number_format((float) $value, 2, ',', ' ') . ' ' . $currency;
?>
@title('Suivi de votre devis')
@meta('referrer', 'no-referrer')
@section('content')
<main class="min-h-screen bg-[#e8eee8] px-4 py-10 text-[#172a24] dark:bg-[#101b18] dark:text-[#edf3e9] sm:px-6">
    <div class="mx-auto max-w-5xl">
        <header class="relative overflow-hidden rounded-2xl bg-[#163a31] px-6 py-8 text-[#f4f3e8] shadow-[0_8px_0_#b4c7b4] dark:shadow-[0_8px_0_#080f0d] sm:px-10 sm:py-10">
            <div class="absolute -right-10 -top-20 size-64 rounded-full border-[34px] border-[#df7a43]/25" aria-hidden="true"></div>
            <p class="relative text-xs font-bold uppercase tracking-[0.2em] text-[#f2b68f]">Espace client · Service Devis</p>
            <div class="relative mt-3 flex flex-wrap items-end justify-between gap-5">
                <div>
                    <h1 class="text-3xl font-black tracking-tight sm:text-4xl">Suivi de votre demande</h1>
                    <p class="mt-2 text-sm text-[#f4f3e8]/75">Référence <span class="font-mono font-bold text-white"><?= $escape($quote['reference'] ?? '') ?></span></p>
                </div>
                <span class="rounded-full border border-white/25 bg-white/10 px-4 py-2 text-sm font-bold">
                    <?= $escape($statusLabels[$quote['status'] ?? ''] ?? 'En cours') ?>
                </span>
            </div>
        </header>

        <?php if (($quote_accepted ?? false) === true): ?>
            <div class="mt-6 rounded-xl border border-emerald-700/30 bg-emerald-50 px-5 py-4 text-sm font-semibold text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200" role="status">
                Votre choix a bien été enregistré. La proposition sélectionnée est acceptée.
            </div>
        <?php endif; ?>

        <section class="mt-7 grid gap-5 lg:grid-cols-[0.85fr_1.15fr]">
            <article class="rounded-2xl border border-[#cbd6cc] bg-[#f7f7f0] p-5 dark:border-[#30433a] dark:bg-[#192923] sm:p-6">
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#a94f28] dark:text-[#f2b68f]">Votre demande</p>
                <h2 class="mt-2 text-xl font-black"><?= $escape($quote['customer_name'] ?? '') ?></h2>
                <?php if (!empty($quote['customer_company'])): ?>
                    <p class="mt-1 text-sm text-[#52645a] dark:text-[#b4c4b8]"><?= $escape($quote['customer_company']) ?></p>
                <?php endif; ?>
                <dl class="mt-5 grid grid-cols-[auto_1fr] gap-x-4 gap-y-3 border-t border-[#dce3db] pt-4 text-sm dark:border-[#30433a]">
                    <dt class="text-[#66756b] dark:text-[#aebdb0]">Reçue le</dt>
                    <dd class="text-right font-semibold"><?= $escape($quote['created_at'] ?? '') ?></dd>
                    <dt class="text-[#66756b] dark:text-[#aebdb0]">Date souhaitée</dt>
                    <dd class="text-right font-semibold"><?= $escape($quote['desired_date'] ?? '—') ?></dd>
                    <dt class="text-[#66756b] dark:text-[#aebdb0]">Expire le</dt>
                    <dd class="text-right font-semibold"><?= $escape($quote['expires_at'] ?? '—') ?></dd>
                    <dt class="text-[#66756b] dark:text-[#aebdb0]">Devise</dt>
                    <dd class="text-right font-semibold"><?= $escape($quote['currency'] ?? '') ?></dd>
                </dl>
                <?php if (!empty($quote['customer_note'])): ?>
                    <div class="mt-5 rounded-xl bg-[#e9eee7] p-4 text-sm dark:bg-[#22372d]">
                        <p class="text-xs font-bold uppercase tracking-wide text-[#66756b] dark:text-[#b4c4b8]">Votre message</p>
                        <p class="mt-2 whitespace-pre-line"><?= $escape($quote['customer_note']) ?></p>
                    </div>
                <?php endif; ?>
            </article>

            <article class="rounded-2xl border border-[#cbd6cc] bg-[#f7f7f0] p-5 dark:border-[#30433a] dark:bg-[#192923] sm:p-6">
                <div class="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#a94f28] dark:text-[#f2b68f]">Récapitulatif</p>
                        <h2 class="mt-2 text-xl font-black">Articles demandés</h2>
                    </div>
                    <p class="text-sm font-bold"><?= $escape($formatMoney($quote['total'] ?? 0, (string) ($quote['currency'] ?? 'MAD'))) ?></p>
                </div>
                <ul class="mt-4 divide-y divide-[#dce3db] dark:divide-[#30433a]">
                    <?php foreach ($items as $item): ?>
                        <li class="flex items-start justify-between gap-4 py-3 text-sm">
                            <span>
                                <span class="block font-bold"><?= $escape($item['item_name'] ?? 'Article') ?></span>
                                <?php if (!empty($item['item_reference'])): ?><span class="mt-1 block text-xs text-[#66756b] dark:text-[#aebdb0]"><?= $escape($item['item_reference']) ?></span><?php endif; ?>
                            </span>
                            <span class="shrink-0 text-right">
                                <span class="block font-semibold"><?= $escape($item['quantity'] ?? '') ?> × <?= $escape($formatMoney($item['unit_price'] ?? 0, (string) ($quote['currency'] ?? 'MAD'))) ?></span>
                                <span class="mt-1 block text-xs text-[#66756b] dark:text-[#aebdb0]"><?= $escape($formatMoney($item['line_total'] ?? 0, (string) ($quote['currency'] ?? 'MAD'))) ?></span>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </article>
        </section>

        <section class="mt-8">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#a94f28] dark:text-[#f2b68f]">Réponses commerciales</p>
                    <h2 class="mt-2 text-2xl font-black">Vos propositions</h2>
                </div>
                <p class="text-sm text-[#66756b] dark:text-[#aebdb0]"><?= count($responses) ?> version<?= count($responses) === 1 ? '' : 's' ?> envoyée<?= count($responses) === 1 ? '' : 's' ?></p>
            </div>
            <?php if ($responses === []): ?>
                <div class="mt-4 rounded-xl border border-dashed border-[#9eafa0] bg-[#f7f7f0] px-5 py-10 text-center text-sm text-[#66756b] dark:border-[#405347] dark:bg-[#192923] dark:text-[#aebdb0]">
                    Aucune proposition n’a encore été envoyée. Cette page affichera les versions dès leur envoi.
                </div>
            <?php else: ?>
                <div class="mt-4 space-y-4">
                    <?php foreach ($responses as $response): ?>
                        <article class="rounded-2xl border border-[#cbd6cc] bg-[#f7f7f0] p-5 dark:border-[#30433a] dark:bg-[#192923] sm:p-6">
                            <header class="flex flex-wrap items-start justify-between gap-4">
                                <div>
                                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-[#66756b] dark:text-[#aebdb0]">Version <?= (int) ($response['version'] ?? 0) ?></p>
                                    <h3 class="mt-1 text-lg font-black"><?= $escape($responseLabels[$response['status'] ?? ''] ?? 'Proposition') ?></h3>
                                    <p class="mt-1 text-sm text-[#66756b] dark:text-[#aebdb0]">
                                        Envoyée le <?= $escape($response['sent_at'] ?? '—') ?>
                                        <?php if (!empty($response['valid_until'])): ?> · Valable jusqu’au <?= $escape($response['valid_until']) ?><?php endif; ?>
                                    </p>
                                </div>
                                <p class="text-xl font-black"><?= $escape($formatMoney($response['total'] ?? 0, (string) ($response['currency'] ?? 'MAD'))) ?></p>
                            </header>
                            <div class="mt-4 overflow-x-auto rounded-xl border border-[#dce3db] dark:border-[#30433a]">
                                <table class="w-full min-w-[32rem] text-left text-sm">
                                    <thead class="bg-[#e9eee7] text-xs uppercase tracking-wide text-[#66756b] dark:bg-[#22372d] dark:text-[#b4c4b8]">
                                        <tr><th class="px-3 py-2">Article</th><th class="px-3 py-2 text-right">Quantité</th><th class="px-3 py-2 text-right">Prix unitaire</th><th class="px-3 py-2 text-right">Total ligne</th></tr>
                                    </thead>
                                    <tbody class="divide-y divide-[#dce3db] dark:divide-[#30433a]">
                                        <?php foreach ($response['lines'] as $line): ?>
                                            <tr>
                                                <td class="px-3 py-2">
                                                    <span class="font-semibold"><?= $escape($line['item_name'] ?? 'Article') ?></span>
                                                    <?php if (!empty($line['description'])): ?><span class="mt-1 block whitespace-pre-line text-xs text-[#66756b] dark:text-[#aebdb0]"><?= $escape($line['description']) ?></span><?php endif; ?>
                                                </td>
                                                <td class="px-3 py-2 text-right"><?= $escape($line['quantity'] ?? '') ?></td>
                                                <td class="px-3 py-2 text-right"><?= $escape($formatMoney($line['unit_price'] ?? 0, (string) ($response['currency'] ?? 'MAD'))) ?></td>
                                                <td class="px-3 py-2 text-right font-semibold"><?= $escape($formatMoney($line['line_total'] ?? 0, (string) ($response['currency'] ?? 'MAD'))) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <dl class="ml-auto mt-4 grid max-w-sm grid-cols-[1fr_auto] gap-x-6 gap-y-2 text-sm">
                                <dt class="text-[#66756b] dark:text-[#aebdb0]">Sous-total</dt>
                                <dd class="text-right font-semibold"><?= $escape($formatMoney($response['subtotal'] ?? 0, (string) ($response['currency'] ?? 'MAD'))) ?></dd>
                                <dt class="text-[#66756b] dark:text-[#aebdb0]">Remises</dt>
                                <dd class="text-right font-semibold">-<?= $escape($formatMoney($response['discount_total'] ?? 0, (string) ($response['currency'] ?? 'MAD'))) ?></dd>
                                <dt class="text-[#66756b] dark:text-[#aebdb0]">Taxes</dt>
                                <dd class="text-right font-semibold"><?= $escape($formatMoney($response['tax_total'] ?? 0, (string) ($response['currency'] ?? 'MAD'))) ?></dd>
                                <dt class="border-t border-[#dce3db] pt-2 font-black dark:border-[#30433a]">Total proposé</dt>
                                <dd class="border-t border-[#dce3db] pt-2 text-right font-black dark:border-[#30433a]"><?= $escape($formatMoney($response['total'] ?? 0, (string) ($response['currency'] ?? 'MAD'))) ?></dd>
                            </dl>
                            <?php if (!empty($response['terms'])): ?>
                                <div class="mt-4 rounded-xl bg-[#e9eee7] p-4 text-sm dark:bg-[#22372d]">
                                    <h4 class="font-bold">Conditions commerciales</h4>
                                    <p class="mt-2 whitespace-pre-line"><?= $escape($response['terms']) ?></p>
                                </div>
                            <?php endif; ?>
                            <?php if (($response['status'] ?? '') === 'sent' && ($quote['status'] ?? '') === 'sent' && !($response['can_accept'] ?? false)): ?>
                                <p class="mt-4 border-t border-[#dce3db] pt-4 text-sm text-[#66756b] dark:border-[#30433a] dark:text-[#aebdb0]">
                                    La validité de cette proposition ou de votre demande est dépassée. Contactez notre équipe pour obtenir une nouvelle offre.
                                </p>
                            <?php endif; ?>
                            <?php if (($response['can_accept'] ?? false) === true): ?>
                                <form method="post" action="/quotes/verification/<?= rawurlencode((string) ($quote['reference'] ?? '')) ?>/accept" class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-[#dce3db] pt-4 dark:border-[#30433a]">
                                    <input type="hidden" name="token" value="<?= $escape($token) ?>">
                                    <input type="hidden" name="response_id" value="<?= (int) ($response['id'] ?? 0) ?>">
                                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token ?? '') ?>">
                                    <p class="max-w-xl text-sm text-[#66756b] dark:text-[#aebdb0]">En acceptant, vous choisissez cette version et les autres propositions en attente seront refusées.</p>
                                    <button type="submit" class="min-h-11 rounded-lg bg-[#163a31] px-5 font-bold text-white transition hover:bg-[#245849] focus:outline-none focus:ring-2 focus:ring-[#df7a43] focus:ring-offset-2 dark:focus:ring-offset-[#192923]">Accepter cette proposition</button>
                                </form>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <footer class="mt-8 border-t border-[#cbd6cc] pt-4 text-xs text-[#66756b] dark:border-[#30433a] dark:text-[#aebdb0]">
            Ce lien privé donne accès au suivi de votre demande. Ne le partagez pas.
        </footer>
    </div>
</main>
@endsection
