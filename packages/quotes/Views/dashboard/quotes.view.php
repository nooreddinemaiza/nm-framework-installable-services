<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section
    data-quotes-dashboard
    data-csv-enabled="<?= ($csv_enabled ?? false) ? '1' : '0' ?>"
    data-pdf-enabled="<?= ($pdf_enabled ?? false) ? '1' : '0' ?>"
    data-email-enabled="<?= ($email_enabled ?? false) ? '1' : '0' ?>"
    data-can-update="<?= ($can_update ?? false) ? '1' : '0' ?>"
    data-can-manage-items="<?= ($can_manage_items ?? false) ? '1' : '0' ?>"
    data-can-manage-status="<?= ($can_manage_status ?? false) ? '1' : '0' ?>"
    data-can-manage-internal-notes="<?= ($can_manage_internal_notes ?? false) ? '1' : '0' ?>"
    data-can-manage-responses="<?= ($can_manage_responses ?? false) ? '1' : '0' ?>"
    data-can-send-email="<?= ($email_enabled ?? false) ? '1' : '0' ?>"
    data-can-delete="<?= ($can_delete ?? false) ? '1' : '0' ?>"
    data-can-export-pdf="<?= ($can_export_pdf ?? false) ? '1' : '0' ?>"
    data-can-export-csv="<?= ($can_export_csv ?? false) ? '1' : '0' ?>"
    class="mx-auto max-w-screen-2xl space-y-6 p-4 sm:p-6"
>
    <header class="flex flex-col gap-4 border-b border-slate-200 pb-5 dark:border-slate-800 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-orange-700 dark:text-orange-300">Ventes · Suivi commercial</p>
            <h1 class="mt-2 text-3xl font-black tracking-tight text-slate-950 dark:text-white">Gestion des devis</h1>
            <p class="mt-1 max-w-2xl text-sm text-slate-600 dark:text-slate-400">Retrouvez les demandes, ajustez les lignes et gardez l’historique des échanges au même endroit.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <?php if (($can_manage_catalog ?? false) === true): ?>
                <a href="/dashboard/quotes/catalog" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800 shadow-sm transition hover:border-[#10302c] dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">Gérer le catalogue</a>
            <?php endif; ?>
            <button type="button" data-quotes-refresh class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800 shadow-sm transition hover:border-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                Actualiser
            </button>
            <?php if (($csv_enabled ?? false) === true && ($can_export_csv ?? false) === true): ?>
                <a href="/dashboard/quotes/csv" class="rounded-lg bg-[#10302c] px-4 py-2 text-sm font-bold text-white shadow-sm transition hover:bg-[#17443e]">Exporter CSV</a>
            <?php endif; ?>
        </div>
    </header>

    <div class="grid gap-3 sm:grid-cols-3">
        <article class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Demandes trouvées</p>
            <p data-quotes-total class="mt-2 text-2xl font-black text-slate-950 dark:text-white">—</p>
        </article>
        <article class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Page</p>
            <p data-quotes-page-label class="mt-2 text-2xl font-black text-slate-950 dark:text-white">1 / 1</p>
        </article>
        <article class="rounded-xl border border-slate-200 bg-[#10302c] p-4 text-white">
            <p class="text-xs font-bold uppercase tracking-wide text-emerald-100">Messagerie</p>
            <p class="mt-2 text-sm font-semibold">
                <?= ($email_enabled ?? false) ? 'Active · contact client disponible' : 'Inactive · configuration requise' ?>
            </p>
        </article>
    </div>

    <div class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 sm:flex-row">
        <label class="min-w-0 flex-1">
            <span class="sr-only">Rechercher un devis</span>
            <input data-quotes-search type="search" autocomplete="off" placeholder="Référence, nom ou e-mail"
                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-orange-500 focus:ring-2 focus:ring-orange-200 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:focus:ring-orange-900">
        </label>
        <label>
            <span class="sr-only">Filtrer par statut</span>
            <select data-quotes-status class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-orange-500 focus:ring-2 focus:ring-orange-200 dark:border-slate-700 dark:bg-slate-950 dark:text-white sm:min-w-52">
                <option value="all">Tous les statuts</option>
                <option value="new">Nouvelle</option>
                <option value="in_progress">En préparation</option>
                <option value="sent">Envoyé</option>
                <option value="accepted">Accepté</option>
                <option value="rejected">Refusé</option>
                <option value="archived">Archivé</option>
                <option value="converted">Converti</option>
            </select>
        </label>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-800">
            <h2 class="font-bold text-slate-900 dark:text-white">Demandes reçues</h2>
            <p data-quotes-feedback class="text-sm text-slate-500" role="status" aria-live="polite"></p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-950">
                    <tr>
                        <th class="px-4 py-3">Référence</th>
                        <th class="px-4 py-3">Client</th>
                        <th class="px-4 py-3">Reçue le</th>
                        <th class="px-4 py-3">Statut</th>
                        <th class="px-4 py-3 text-right">Total</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody data-quotes-rows class="divide-y divide-slate-100 dark:divide-slate-800"></tbody>
            </table>
        </div>
        <div data-quotes-empty hidden class="px-4 py-12 text-center">
            <p class="font-bold text-slate-900 dark:text-white">Aucun devis trouvé</p>
            <p class="mt-1 text-sm text-slate-500">Essayez une autre recherche ou un autre statut.</p>
        </div>
        <div data-quotes-error hidden class="px-4 py-8 text-center text-sm font-semibold text-red-700 dark:text-red-300" role="alert"></div>
        <div class="flex items-center justify-between border-t border-slate-200 px-4 py-3 dark:border-slate-800">
            <button type="button" data-quotes-previous class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-700">Précédent</button>
            <span data-quotes-page-current class="text-sm text-slate-500">Page 1</span>
            <button type="button" data-quotes-next class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-700">Suivant</button>
        </div>
    </div>

    <dialog data-quote-dialog aria-labelledby="quote-dialog-title"
        class="m-auto max-h-[92vh] w-[min(70rem,calc(100vw-1.5rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/60 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
        <div class="flex max-h-[92vh] flex-col">
            <header class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4 dark:border-slate-800 sm:px-7">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-orange-700 dark:text-orange-300">Dossier commercial</p>
                    <h2 id="quote-dialog-title" data-quote-title class="mt-1 text-2xl font-black">Devis</h2>
                </div>
                <button type="button" data-quote-close aria-label="Fermer le détail du devis" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-700">Fermer</button>
            </header>
            <div class="overflow-y-auto px-5 py-5 sm:px-7">
                <div data-quote-detail-panel class="space-y-5">
                    <div class="grid gap-4 lg:grid-cols-[1fr_auto]">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="rounded-xl bg-slate-50 p-4 dark:bg-slate-950">
                                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Client</p>
                                <p data-quote-customer class="mt-2 font-bold"></p>
                                <p data-quote-email class="mt-1 break-all text-sm text-slate-600 dark:text-slate-400"></p>
                                <p data-quote-phone class="mt-1 text-sm text-slate-600 dark:text-slate-400"></p>
                                <p data-quote-company class="mt-1 text-sm text-slate-600 dark:text-slate-400"></p>
                                <p data-quote-address class="mt-2 whitespace-pre-line text-sm text-slate-600 dark:text-slate-400"></p>
                            </div>
                            <div class="rounded-xl bg-slate-50 p-4 dark:bg-slate-950">
                                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Suivi</p>
                                <p class="mt-2 text-sm">Créé le <strong data-quote-created></strong></p>
                                <p class="mt-1 text-sm">Expire le <strong data-quote-expires></strong></p>
                                <p class="mt-1 text-sm">Date souhaitée <strong data-quote-desired-date></strong></p>
                                <p class="mt-1 text-sm">Budget indicatif <strong data-quote-budget></strong></p>
                                <?php if (($can_manage_status ?? false) === true): ?>
                                    <div class="mt-3 flex items-center gap-2">
                                        <label for="quote-status-select" class="text-sm font-semibold">Statut</label>
                                        <select id="quote-status-select" data-quote-status class="min-w-36 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                                            <option value="new">Nouvelle</option>
                                            <option value="in_progress">En préparation</option>
                                            <option value="sent">Envoyé</option>
                                            <option value="accepted">Accepté</option>
                                            <option value="rejected">Refusé</option>
                                            <option value="archived">Archivé</option>
                                            <option value="converted">Converti</option>
                                        </select>
                                        <button type="button" data-quote-save-status class="rounded-lg bg-[#10302c] px-3 py-1.5 text-sm font-bold text-white">Appliquer</button>
                                    </div>
                                <?php else: ?>
                                    <p class="mt-3 text-sm">Statut : <strong data-quote-status-label></strong></p>
                                <?php endif; ?>
                                <p data-quote-status-feedback class="mt-2 text-sm" role="status" aria-live="polite"></p>
                            </div>
                        </div>
                        <div class="flex flex-wrap content-start gap-2">
                            <?php if (($can_update ?? false) === true): ?>
                                <button type="button" data-quote-edit-toggle class="rounded-lg bg-orange-500 px-4 py-2 text-sm font-bold text-white hover:bg-orange-600">Modifier</button>
                            <?php endif; ?>
                            <?php if (($email_enabled ?? false) === true && ($can_update ?? false) === true): ?>
                                <button type="button" data-quote-email-toggle class="rounded-lg border border-[#10302c] px-4 py-2 text-sm font-bold text-[#10302c] dark:border-emerald-500 dark:text-emerald-300">Écrire au client</button>
                            <?php endif; ?>
                            <?php if (($can_manage_responses ?? false) === true): ?>
                                <button type="button" data-quote-response-toggle class="rounded-lg border border-orange-500 px-4 py-2 text-sm font-bold text-orange-800 dark:text-orange-300">Préparer une proposition</button>
                            <?php endif; ?>
                            <?php if (($pdf_enabled ?? false) === true && ($can_export_pdf ?? false) === true): ?>
                                <a data-quote-pdf target="_blank" rel="noopener" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700">PDF</a>
                            <?php endif; ?>
                            <?php if (($csv_enabled ?? false) === true && ($can_export_csv ?? false) === true): ?>
                                <a data-quote-csv target="_blank" rel="noopener" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700">CSV</a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <section>
                        <div class="flex items-center justify-between">
                            <h3 class="text-lg font-black">Articles sélectionnés</h3>
                            <p data-quote-total class="text-lg font-black text-[#10302c] dark:text-emerald-300"></p>
                        </div>
                        <div class="mt-2 overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                            <table class="w-full min-w-[620px] text-left text-sm">
                                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-950">
                                    <tr><th class="px-3 py-2">Article</th><th class="px-3 py-2 text-right">Qté</th><th class="px-3 py-2 text-right">Prix unitaire</th><th class="px-3 py-2 text-right">Total</th></tr>
                                </thead>
                                <tbody data-quote-lines class="divide-y divide-slate-100 dark:divide-slate-800"></tbody>
                            </table>
                        </div>
                    </section>

                    <section class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                        <div class="flex items-center justify-between gap-3">
                            <div><h3 class="font-bold">Pièces jointes du client</h3><p class="mt-1 text-xs text-slate-500">Fichiers conservés dans le stockage privé du service.</p></div>
                        </div>
                        <ul data-quote-attachments class="mt-3 flex flex-wrap gap-2"></ul>
                    </section>

                    <section class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                        <div class="flex items-center justify-between gap-3">
                            <div><h3 class="font-bold">Propositions commerciales</h3><p class="mt-1 text-xs text-slate-500">Chaque envoi crée une nouvelle version, conservée avec son PDF.</p></div>
                            <?php if (($can_manage_responses ?? false) === true): ?>
                                <button type="button" data-quote-response-toggle class="rounded-lg bg-[#10302c] px-3 py-2 text-sm font-bold text-white">Nouvelle version</button>
                            <?php endif; ?>
                        </div>
                        <ol data-quote-responses class="mt-3 space-y-2"></ol>
                    </section>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <section class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                            <h3 class="font-bold">Message du client</h3>
                            <p data-quote-customer-note class="mt-2 whitespace-pre-line text-sm text-slate-600 dark:text-slate-400"></p>
                        </section>
                        <section data-quote-internal-note-panel class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                            <h3 class="font-bold">Note interne</h3>
                            <p data-quote-internal-note class="mt-2 whitespace-pre-line text-sm text-slate-600 dark:text-slate-400"></p>
                        </section>
                    </div>
                    <section>
                        <h3 class="text-lg font-black">Historique</h3>
                        <ol data-quote-history class="mt-2 space-y-3 border-l-2 border-slate-200 pl-4 dark:border-slate-700"></ol>
                    </section>
                </div>

                <form data-quote-edit-form hidden class="space-y-5">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h3 class="text-xl font-black">Modifier le devis</h3>
                            <p class="mt-1 text-sm text-slate-500">Les prix des articles existants restent des instantanés. Les nouveaux articles sont revérifiés dans le catalogue.</p>
                        </div>
                        <button type="button" data-quote-cancel-edit class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-700">Annuler</button>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <?php foreach ([
                            'customer_name' => ['Nom du client', 'text'],
                            'customer_email' => ['E-mail', 'email'],
                            'customer_phone' => ['Téléphone', 'text'],
                            'customer_company' => ['Société', 'text'],
                            'expires_at' => ['Date d’expiration', 'date'],
                            'desired_date' => ['Date souhaitée', 'date'],
                            'customer_budget' => ['Budget indicatif', 'number'],
                            'currency' => ['Devise', 'text'],
                        ] as $field => [$label, $type]): ?>
                            <label class="grid gap-1 text-sm font-semibold">
                                <span><?= $escape($label) ?></span>
                                <input data-quote-edit-field="<?= $escape($field) ?>" type="<?= $escape($type) ?>" maxlength="<?= $field === 'currency' ? '3' : '190' ?>" class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal outline-none focus:border-orange-500 focus:ring-2 focus:ring-orange-200 dark:border-slate-700 dark:bg-slate-950">
                            </label>
                        <?php endforeach; ?>
                        <label class="grid gap-1 text-sm font-semibold sm:col-span-2">
                            <span>Adresse</span>
                            <textarea data-quote-edit-field="customer_address" rows="2" class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal outline-none focus:border-orange-500 dark:border-slate-700 dark:bg-slate-950"></textarea>
                        </label>
                        <label class="grid gap-1 text-sm font-semibold sm:col-span-2">
                            <span>Message du client</span>
                            <textarea data-quote-edit-field="customer_note" rows="3" class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal outline-none focus:border-orange-500 dark:border-slate-700 dark:bg-slate-950"></textarea>
                        </label>
                        <?php if (($can_manage_internal_notes ?? false) === true): ?>
                            <label class="grid gap-1 text-sm font-semibold sm:col-span-2">
                                <span>Note interne</span>
                                <textarea data-quote-edit-field="internal_note" rows="3" class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal outline-none focus:border-orange-500 dark:border-slate-700 dark:bg-slate-950"></textarea>
                            </label>
                        <?php endif; ?>
                    </div>
                    <?php if (($can_manage_items ?? false) === true): ?>
                        <section class="space-y-3 border-t border-slate-200 pt-4 dark:border-slate-800">
                            <div>
                                <h4 class="font-black">Lignes du devis</h4>
                                <p class="text-sm text-slate-500">Ajustez quantité, prix, remise et taxe, ou recherchez un article à ajouter.</p>
                            </div>
                            <label class="grid gap-1 text-sm font-semibold">
                                <span>Ajouter depuis le catalogue</span>
                                <input data-quote-product-search type="search" autocomplete="off" placeholder="Nom ou référence du produit"
                                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950">
                            </label>
                            <div data-quote-product-results class="grid gap-2"></div>
                            <div data-quote-edit-lines class="space-y-3"></div>
                        </section>
                    <?php endif; ?>
                    <div data-quote-edit-feedback class="text-sm" role="status" aria-live="polite"></div>
                    <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                        <button type="button" data-quote-cancel-edit class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700">Annuler</button>
                        <button type="submit" class="rounded-lg bg-orange-500 px-5 py-2 text-sm font-bold text-white hover:bg-orange-600">Enregistrer les modifications</button>
                    </div>
                </form>

                <?php if (($can_manage_responses ?? false) === true): ?>
                    <form data-quote-response-form hidden class="space-y-5">
                        <div class="flex items-start justify-between gap-3">
                            <div><h3 class="text-xl font-black">Préparer une proposition</h3><p class="mt-1 text-sm text-slate-500">Les lignes reprennent la demande. Les modifications n’altèrent pas les articles d’origine.</p></div>
                            <button type="button" data-quote-cancel-response class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-700">Retour</button>
                        </div>
                        <input type="hidden" name="response_id">
                        <div data-quote-response-lines class="space-y-3"></div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="grid gap-1 text-sm font-semibold"><span>Devise</span><input name="currency" required minlength="3" maxlength="3" class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal uppercase dark:border-slate-700 dark:bg-slate-950"></label>
                            <label class="grid gap-1 text-sm font-semibold"><span>Valide jusqu’au</span><input name="valid_until" type="date" class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950"></label>
                            <label class="grid gap-1 text-sm font-semibold sm:col-span-2"><span>Conditions commerciales</span><textarea name="terms" rows="4" maxlength="5000" class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950"></textarea></label>
                        </div>
                        <div data-quote-response-feedback class="text-sm" role="status" aria-live="polite"></div>
                        <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                            <button type="submit" class="rounded-lg border border-[#10302c] px-4 py-2 text-sm font-bold text-[#10302c] dark:text-emerald-300">Enregistrer le brouillon</button>
                            <button type="button" data-quote-send-response class="rounded-lg bg-[#10302c] px-4 py-2 text-sm font-bold text-white">Envoyer au client par e-mail</button>
                        </div>
                    </form>
                <?php endif; ?>

                <?php if (($email_enabled ?? false) === true && ($can_update ?? false) === true): ?>
                    <form data-quote-email-form hidden class="space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h3 class="text-xl font-black">Écrire au client</h3>
                                <p class="mt-1 text-sm text-slate-500">Le message sera envoyé à <span data-quote-email-recipient class="font-semibold"></span>.</p>
                            </div>
                            <button type="button" data-quote-cancel-email class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-700">Retour</button>
                        </div>
                        <label class="grid gap-1 text-sm font-semibold">
                            <span>Objet</span>
                            <input name="subject" required maxlength="190" class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950">
                        </label>
                        <label class="grid gap-1 text-sm font-semibold">
                            <span>Message</span>
                            <textarea name="message" required maxlength="5000" rows="8" class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950"></textarea>
                        </label>
                        <div data-quote-email-feedback class="text-sm" role="status" aria-live="polite"></div>
                        <div class="flex justify-end">
                            <button type="submit" class="rounded-lg bg-[#10302c] px-5 py-2 font-bold text-white">Envoyer le courriel</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </dialog>
</section>
<script src="/dashboard/service-assets/quotes/quotes-management.js" defer></script>
