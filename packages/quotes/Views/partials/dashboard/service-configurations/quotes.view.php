<?php
$settings = app()->get(\NM\Services\Quotes\Quotes\QuoteConfigurationStore::class)->values();
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$checked = static fn(string $field): string => (($settings[$field] ?? false) === true) ? ' checked' : '';
$toggles = [
    'public_requests_enabled' => ['Demandes publiques', 'Autorise les formulaires de devis sur les pages du site.'],
    'product_requests_enabled' => ['Depuis les produits', 'Affiche la demande depuis une fiche produit.'],
    'category_requests_enabled' => ['Depuis les catégories', 'Propose une demande depuis les pages de catégories.'],
    'brand_requests_enabled' => ['Depuis les marques', 'Propose une demande depuis les pages de marques.'],
    'allow_anonymous' => ['Visiteurs non connectés', 'Autorise les demandes sans compte client.'],
    'require_phone' => ['Téléphone obligatoire', 'Le numéro devient requis dans le formulaire public.'],
    'pdf_enabled' => ['Exporter en PDF', 'Active le téléchargement des devis au format PDF.'],
    'csv_enabled' => ['Exporter en CSV', 'Active l’export des devis en tableau CSV.'],
];
?>
<dialog id="quotes-service-configuration" data-service-configuration="quotes"
    aria-labelledby="quotes-configuration-title"
    class="m-auto max-h-[92vh] w-[min(54rem,calc(100vw-1.5rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/60 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
    <form method="post" action="/dashboard/quotes/configuration" class="flex max-h-[92vh] flex-col">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token ?? '') ?>">
        <header class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4 dark:border-slate-800 sm:px-7">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-orange-700 dark:text-orange-300">Service indépendant</p>
                <h2 id="quotes-configuration-title" class="mt-1 text-2xl font-black">Configuration des devis</h2>
                <p class="mt-1 text-sm text-slate-500">Définissez les points d’entrée, les règles de saisie et les options commerciales.</p>
            </div>
            <button type="button" aria-label="Fermer la configuration" onclick="this.closest('dialog').close()"
                class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-700">Fermer</button>
        </header>
        <div class="space-y-6 overflow-y-auto px-5 py-5 sm:px-7">
            <section>
                <h3 class="font-black">Disponibilité et accès</h3>
                <p class="mt-1 text-sm text-slate-500">Choisissez où les clients peuvent déposer une demande.</p>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <?php foreach (array_slice($toggles, 0, 6, true) as $field => [$label, $description]): ?>
                        <label class="flex cursor-pointer gap-3 rounded-xl border border-slate-200 p-3 transition hover:border-[#10302c] dark:border-slate-800 dark:hover:border-emerald-500">
                            <input type="hidden" name="<?= $escape($field) ?>" value="0">
                            <input class="mt-1 size-4 accent-[#10302c]" type="checkbox" name="<?= $escape($field) ?>" value="1"<?= $checked($field) ?>>
                            <span>
                                <span class="block text-sm font-bold"><?= $escape($label) ?></span>
                                <span class="mt-1 block text-xs text-slate-500"><?= $escape($description) ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p class="mt-3 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-950 dark:bg-emerald-950/40 dark:text-emerald-100">
                    Le contact par courriel est disponible automatiquement lorsque la messagerie du framework est activée et configurée.
                </p>
            </section>

            <section>
                <h3 class="font-black">Notifications et conditions commerciales</h3>
                <p class="mt-1 text-sm text-slate-500">Les e-mails nécessitent une messagerie configurée. Les propositions restent consultables dans l’historique même si l’envoi échoue.</p>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <?php foreach (array_slice($toggles, 6, null, true) as $field => [$label, $description]): ?>
                        <label class="flex cursor-pointer gap-3 rounded-xl border border-slate-200 p-3 transition hover:border-[#10302c] dark:border-slate-800 dark:hover:border-emerald-500">
                            <input type="hidden" name="<?= $escape($field) ?>" value="0">
                            <input class="mt-1 size-4 accent-[#10302c]" type="checkbox" name="<?= $escape($field) ?>" value="1"<?= $checked($field) ?>>
                            <span>
                                <span class="block text-sm font-bold"><?= $escape($label) ?></span>
                                <span class="mt-1 block text-xs text-slate-500"><?= $escape($description) ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                    <label class="grid gap-1 text-sm font-semibold">
                        <span>Validité par défaut (jours)</span>
                        <input class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950" type="number" name="default_validity_days" min="1" max="365" value="<?= $escape($settings['default_validity_days'] ?? 30) ?>">
                    </label>
                    <label class="grid gap-1 text-sm font-semibold">
                        <span>Devise par défaut</span>
                        <input class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal uppercase dark:border-slate-700 dark:bg-slate-950" type="text" name="default_currency" minlength="3" maxlength="3" value="<?= $escape($settings['default_currency'] ?? 'MAD') ?>">
                    </label>
                    <label class="grid gap-1 text-sm font-semibold sm:col-span-2">
                        <span>E-mail de notification pour les nouvelles demandes</span>
                        <input class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950" type="email" name="notification_email" maxlength="190" value="<?= $escape($settings['notification_email'] ?? '') ?>" placeholder="ventes@example.com">
                        <span class="text-xs font-normal text-slate-500">Laissez vide pour ne pas envoyer de notification à l’équipe commerciale.</span>
                    </label>
                    <label class="grid gap-1 text-sm font-semibold">
                        <span>Nombre maximal de lignes par devis</span>
                        <input class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950" type="number" name="max_lines" min="1" max="500" value="<?= $escape($settings['max_lines'] ?? 100) ?>">
                    </label>
                    <label class="grid gap-1 text-sm font-semibold">
                        <span>Quantité maximale par ligne</span>
                        <input class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950" type="number" name="max_quantity_per_line" min="1" max="1000000" value="<?= $escape($settings['max_quantity_per_line'] ?? 1000) ?>">
                    </label>
                    <label class="grid gap-1 text-sm font-semibold sm:col-span-2">
                        <span>Résultats maximum pour la recherche de produits</span>
                        <input class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950 sm:max-w-48" type="number" name="max_search_results" min="1" max="100" value="<?= $escape($settings['max_search_results'] ?? 20) ?>">
                    </label>
                    <label class="grid gap-1 text-sm font-semibold sm:col-span-2">
                        <span>Conditions commerciales par défaut</span>
                        <textarea class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950" name="commercial_terms" rows="4"><?= $escape($settings['commercial_terms'] ?? '') ?></textarea>
                    </label>
                </div>
            </section>
        </div>
        <footer class="flex justify-end gap-2 border-t border-slate-200 px-5 py-4 dark:border-slate-800 sm:px-7">
            <button type="button" onclick="this.closest('dialog').close()" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700">Annuler</button>
            <button type="submit" class="rounded-lg bg-[#10302c] px-5 py-2 text-sm font-bold text-white hover:bg-[#17443e]">Enregistrer la configuration</button>
        </footer>
    </form>
</dialog>
