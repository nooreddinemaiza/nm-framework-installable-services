<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<div data-quote-request-root
     data-quote-source="<?= $escape($quote_source ?? 'category') ?>"
     data-quote-category="<?= (int) ($quote_category_id ?? 0) ?>"
     data-quote-brand="<?= (int) ($quote_brand_id ?? 0) ?>"
     data-quote-item="<?= (int) ($quote_item_id ?? 0) ?>"
     data-quote-item-name="<?= $escape($quote_item_name ?? '') ?>">
    <button type="button" data-quote-open
        class="inline-flex min-h-11 items-center justify-center gap-2 rounded-md border-2 border-[#10302c] bg-[#10302c] px-5 text-sm font-bold text-white shadow-[0_3px_0_#071c19] transition hover:-translate-y-0.5 hover:bg-[#17443e] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-orange-500">
        Demander un devis
    </button>
    <dialog data-quote-dialog aria-labelledby="quote-request-title"
        class="m-auto max-h-[92vh] w-[min(48rem,calc(100vw-1.5rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/60">
        <form data-quote-form class="flex max-h-[92vh] flex-col" method="post">
            <header class="border-b border-slate-200 bg-[#10302c] px-5 py-5 text-white sm:px-7">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-200">Votre projet, notre réponse</p>
                        <h2 id="quote-request-title" class="mt-2 text-2xl font-black">Demander un devis</h2>
                        <p class="mt-1 text-sm text-emerald-50">Indiquez vos coordonnées et les articles qui vous intéressent.</p>
                    </div>
                    <button type="button" data-quote-close aria-label="Fermer le formulaire de devis"
                        class="rounded-lg border border-white/30 px-3 py-2 text-sm font-semibold text-white hover:bg-white/10">Fermer</button>
                </div>
            </header>
            <div class="space-y-5 overflow-y-auto px-5 py-5 sm:px-7">
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="grid gap-1 text-sm font-semibold">
                        <span>Nom complet <span aria-hidden="true">*</span></span>
                        <input class="rounded-lg border border-slate-300 px-3 py-2.5 font-normal outline-none focus:border-orange-500 focus:ring-2 focus:ring-orange-100" name="customer_name" required maxlength="190" autocomplete="name">
                    </label>
                    <label class="grid gap-1 text-sm font-semibold">
                        <span>Adresse e-mail <span aria-hidden="true">*</span></span>
                        <input class="rounded-lg border border-slate-300 px-3 py-2.5 font-normal outline-none focus:border-orange-500 focus:ring-2 focus:ring-orange-100" name="customer_email" type="email" required maxlength="190" autocomplete="email">
                    </label>
                    <label class="grid gap-1 text-sm font-semibold">
                        <span>Téléphone</span>
                        <input class="rounded-lg border border-slate-300 px-3 py-2.5 font-normal outline-none focus:border-orange-500 focus:ring-2 focus:ring-orange-100" name="customer_phone" maxlength="40" autocomplete="tel">
                    </label>
                    <label class="grid gap-1 text-sm font-semibold">
                        <span>Société</span>
                        <input class="rounded-lg border border-slate-300 px-3 py-2.5 font-normal outline-none focus:border-orange-500 focus:ring-2 focus:ring-orange-100" name="customer_company" maxlength="190" autocomplete="organization">
                    </label>
                </div>
                <input type="hidden" name="source" value="<?= $escape($quote_source ?? 'category') ?>">
                <section class="rounded-xl border border-slate-200 p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h3 class="font-black">Votre sélection</h3>
                            <p class="mt-1 text-sm text-slate-500">Vous pouvez ajuster les quantités avant l’envoi.</p>
                        </div>
                    </div>
                    <?php if (($quote_source ?? '') === 'product'): ?>
                        <p class="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-sm font-bold"><?= $escape($quote_item_name ?? '') ?></p>
                    <?php else: ?>
                        <label class="mt-3 grid gap-1 text-sm font-semibold">
                            <span>Rechercher un produit ou service</span>
                            <input data-quote-search class="rounded-lg border border-slate-300 px-3 py-2 font-normal outline-none focus:border-orange-500" type="search" placeholder="Nom ou référence" autocomplete="off">
                        </label>
                    <?php endif; ?>
                    <div data-quote-results class="mt-3 grid gap-2"></div>
                    <div data-quote-search-results class="mt-3 grid gap-2"></div>
                </section>
                <label class="grid gap-1 text-sm font-semibold">
                    <span>Remarque</span>
                    <textarea class="rounded-lg border border-slate-300 px-3 py-2 font-normal outline-none focus:border-orange-500" name="customer_note" rows="3" maxlength="5000" placeholder="Précisez un délai, une variante ou toute autre information utile."></textarea>
                </label>
                <p data-quote-status class="min-h-5 text-sm" role="status" aria-live="polite"></p>
            </div>
            <footer class="flex flex-col-reverse gap-2 border-t border-slate-200 bg-slate-50 px-5 py-4 dark:bg-slate-950 sm:flex-row sm:justify-end sm:px-7">
                <button type="button" data-quote-close class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold">Annuler</button>
                <button type="submit" class="rounded-lg bg-orange-500 px-5 py-2.5 text-sm font-black text-white transition hover:bg-orange-600 disabled:cursor-not-allowed disabled:opacity-60">Envoyer la demande</button>
            </footer>
        </form>
        <div data-quote-success hidden class="space-y-4 p-6 text-emerald-950 sm:p-8" role="status">
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-5">
                <h3 class="text-xl font-black">Votre demande est enregistrée</h3>
                <p class="mt-1 text-sm">Référence : <strong data-quote-success-reference></strong>. Notre équipe pourra vous recontacter.</p>
            </div>
            <div class="flex justify-end">
                <button type="button" data-quote-close class="rounded-lg bg-[#10302c] px-5 py-2.5 text-sm font-bold text-white">Fermer</button>
            </div>
        </div>
    </dialog>
</div>
