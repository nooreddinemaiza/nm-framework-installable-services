<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$columns = [
    ['key' => 'offer', 'label' => 'Offre', 'sortable' => false],
    ['key' => 'type', 'label' => 'Type', 'sortable' => false],
    ['key' => 'price', 'label' => 'Prix indicatif', 'sortable' => false],
    ['key' => 'status', 'label' => 'Statut', 'sortable' => false],
    ['key' => 'actions', 'label' => 'Actions', 'align' => 'right', 'sortable' => false],
];
?>
@cdn('scripts', '/dashboard/service-assets/quotes/quotes-catalog.js')
<section data-quote-catalog-admin data-csrf="<?= $escape($csrf_token ?? '') ?>" class="mx-auto max-w-screen-2xl space-y-5 p-4 sm:p-6">
    <header class="flex flex-col gap-4 border-b border-zinc-200 pb-5 dark:border-zinc-800 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-orange-700 dark:text-orange-300">Ventes · Devis</p>
            <h1 class="mt-2 text-3xl font-black tracking-tight text-zinc-950 dark:text-white">Catalogue des devis</h1>
            <p class="mt-1 max-w-2xl text-sm text-zinc-600 dark:text-zinc-400">Gérez produits, services, forfaits, catégories et options visibles dans le parcours public.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="/dashboard/quotes" class="inline-flex min-h-10 items-center rounded-md border border-zinc-300 px-4 text-sm font-semibold text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-900">Demandes</a>
            <a href="/quotes/catalog" target="_blank" rel="noopener" class="inline-flex min-h-10 items-center rounded-md border border-zinc-300 px-4 text-sm font-semibold text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-900">Voir le catalogue public</a>
            <button type="button" data-category-new class="rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold dark:border-zinc-700">Nouvelle catégorie</button>
            <button type="button" data-item-new class="rounded-md bg-[#10302c] px-4 py-2 text-sm font-bold text-white">Nouvelle offre</button>
        </div>
    </header>

    <div class="grid gap-3 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-950 sm:grid-cols-4">
        <label class="grid gap-1 text-xs font-semibold text-zinc-600 dark:text-zinc-400 sm:col-span-2">
            <span>Rechercher</span>
            <input data-catalog-search type="search" class="min-h-10 rounded-md border border-zinc-300 bg-white px-3 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white" placeholder="Nom ou référence">
        </label>
        <label class="grid gap-1 text-xs font-semibold text-zinc-600 dark:text-zinc-400">
            <span>Type</span>
            <select data-catalog-type class="min-h-10 rounded-md border border-zinc-300 bg-white px-3 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
                <option value="all">Tous</option><option value="product">Produit</option><option value="service">Service</option><option value="bundle">Forfait</option>
            </select>
        </label>
        <label class="grid gap-1 text-xs font-semibold text-zinc-600 dark:text-zinc-400">
            <span>Statut</span>
            <select data-catalog-status class="min-h-10 rounded-md border border-zinc-300 bg-white px-3 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
                <option value="all">Tous</option><option value="active">Actifs</option><option value="draft">Brouillons</option><option value="archived">Archivés</option>
            </select>
        </label>
    </div>

    <section class="overflow-hidden rounded-lg border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-950">
        <header class="flex items-center justify-between border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
            <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">Offres commerciales</h2>
            <p data-catalog-feedback class="text-sm text-zinc-500" role="status" aria-live="polite"></p>
        </header>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="bg-zinc-50 text-xs uppercase tracking-wide text-zinc-500 dark:bg-zinc-900">
                    <tr><?php foreach ($columns as $column): ?><th class="px-4 py-3<?= ($column['align'] ?? '') === 'right' ? ' text-right' : '' ?>"><?= $escape($column['label']) ?></th><?php endforeach; ?></tr>
                </thead>
                <tbody data-catalog-rows class="divide-y divide-zinc-100 dark:divide-zinc-800"></tbody>
            </table>
        </div>
        <div data-catalog-empty hidden class="px-4 py-12 text-center text-sm text-zinc-500">Aucune offre trouvée.</div>
        <div data-catalog-error hidden class="px-4 py-8 text-center text-sm font-semibold text-red-700 dark:text-red-300" role="alert"></div>
        <div class="flex items-center justify-between border-t border-zinc-200 px-4 py-3 dark:border-zinc-800">
            <button type="button" data-catalog-previous class="rounded-md border border-zinc-300 px-3 py-2 text-sm font-semibold disabled:opacity-40 dark:border-zinc-700">Précédent</button>
            <span data-catalog-page class="text-sm text-zinc-500">Page 1</span>
            <button type="button" data-catalog-next class="rounded-md border border-zinc-300 px-3 py-2 text-sm font-semibold disabled:opacity-40 dark:border-zinc-700">Suivant</button>
        </div>
    </section>

    <section class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-950">
        <div class="flex items-center justify-between gap-3">
            <div><h2 class="font-semibold text-zinc-900 dark:text-white">Catégories</h2><p class="text-sm text-zinc-500">Les catégories actives servent aux filtres du catalogue public.</p></div>
            <button type="button" data-category-new class="rounded-md border border-zinc-300 px-3 py-2 text-sm font-semibold dark:border-zinc-700">Ajouter</button>
        </div>
        <div data-category-list class="mt-3 flex flex-wrap gap-2"></div>
    </section>
</section>

<dialog data-catalog-item-dialog class="m-auto max-h-[92vh] w-[min(58rem,calc(100vw-1.5rem))] overflow-hidden rounded-xl border border-zinc-200 bg-white p-0 text-zinc-900 shadow-2xl backdrop:bg-zinc-950/60 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
    <form data-catalog-item-form class="flex max-h-[92vh] flex-col">
        <input type="hidden" name="id">
        <header class="flex items-center justify-between border-b border-zinc-200 px-5 py-4 dark:border-zinc-800">
            <div><p class="text-xs font-bold uppercase tracking-wide text-orange-700">Catalogue Devis</p><h2 data-item-dialog-title class="text-xl font-black">Nouvelle offre</h2></div>
            <button type="button" data-dialog-close class="rounded-md border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700">Fermer</button>
        </header>
        <div class="grid gap-4 overflow-y-auto p-5 sm:grid-cols-2">
            <label class="grid gap-1 text-sm font-semibold"><span>Nom</span><input name="name" required maxlength="190" class="rounded-md border border-zinc-300 px-3 py-2 font-normal dark:border-zinc-700 dark:bg-zinc-900"></label>
            <label class="grid gap-1 text-sm font-semibold"><span>Slug</span><input name="slug" maxlength="220" class="rounded-md border border-zinc-300 px-3 py-2 font-normal dark:border-zinc-700 dark:bg-zinc-900"></label>
            <label class="grid gap-1 text-sm font-semibold"><span>Type</span><select name="item_type" required class="rounded-md border border-zinc-300 px-3 py-2 font-normal dark:border-zinc-700 dark:bg-zinc-900"><option value="product">Produit</option><option value="service">Service</option><option value="bundle">Forfait</option></select></label>
            <label class="grid gap-1 text-sm font-semibold"><span>Catégorie</span><select name="category_id" data-item-category class="rounded-md border border-zinc-300 px-3 py-2 font-normal dark:border-zinc-700 dark:bg-zinc-900"><option value="">Sans catégorie</option></select></label>
            <label class="grid gap-1 text-sm font-semibold"><span>Référence</span><input name="reference" maxlength="190" class="rounded-md border border-zinc-300 px-3 py-2 font-normal dark:border-zinc-700 dark:bg-zinc-900"></label>
            <label class="grid gap-1 text-sm font-semibold"><span>Statut</span><select name="status" class="rounded-md border border-zinc-300 px-3 py-2 font-normal dark:border-zinc-700 dark:bg-zinc-900"><option value="draft">Brouillon</option><option value="active">Actif</option><option value="archived">Archivé</option></select></label>
            <label class="grid gap-1 text-sm font-semibold"><span>Tarification</span><select name="price_mode" data-price-mode class="rounded-md border border-zinc-300 px-3 py-2 font-normal dark:border-zinc-700 dark:bg-zinc-900"><option value="quote">Sur demande</option><option value="fixed">Prix indicatif</option></select></label>
            <label data-price-field class="grid gap-1 text-sm font-semibold"><span>Prix indicatif</span><input name="indicative_price" type="number" min="0" step="0.01" class="rounded-md border border-zinc-300 px-3 py-2 font-normal dark:border-zinc-700 dark:bg-zinc-900"></label>
            <label class="grid gap-1 text-sm font-semibold"><span>Devise</span><input name="currency" value="MAD" minlength="3" maxlength="3" class="rounded-md border border-zinc-300 px-3 py-2 font-normal uppercase dark:border-zinc-700 dark:bg-zinc-900"></label>
            <label class="grid gap-1 text-sm font-semibold sm:col-span-2"><span>Image (URL HTTP(S) ou chemin local)</span><input name="image_url" maxlength="1000" class="rounded-md border border-zinc-300 px-3 py-2 font-normal dark:border-zinc-700 dark:bg-zinc-900"></label>
            <label class="grid gap-1 text-sm font-semibold sm:col-span-2"><span>Description courte</span><textarea name="short_description" maxlength="500" rows="2" class="rounded-md border border-zinc-300 px-3 py-2 font-normal dark:border-zinc-700 dark:bg-zinc-900"></textarea></label>
            <label class="grid gap-1 text-sm font-semibold sm:col-span-2"><span>Description complète</span><textarea name="description" maxlength="20000" rows="5" class="rounded-md border border-zinc-300 px-3 py-2 font-normal dark:border-zinc-700 dark:bg-zinc-900"></textarea></label>
            <section class="space-y-3 sm:col-span-2">
                <div class="flex items-center justify-between"><div><h3 class="font-bold">Options et variantes</h3><p class="text-xs text-zinc-500">Un seul choix par groupe; les groupes obligatoires sont requis avant l’ajout au panier.</p></div><button type="button" data-option-add class="rounded-md border border-zinc-300 px-3 py-2 text-sm font-semibold dark:border-zinc-700">Ajouter une option</button></div>
                <div data-option-list class="space-y-2"></div>
            </section>
            <p data-item-form-error class="hidden text-sm font-semibold text-red-700 sm:col-span-2" role="alert"></p>
        </div>
        <footer class="flex justify-end gap-2 border-t border-zinc-200 px-5 py-4 dark:border-zinc-800">
            <button type="button" data-dialog-close class="rounded-md border border-zinc-300 px-4 py-2 text-sm font-semibold dark:border-zinc-700">Annuler</button>
            <button type="submit" class="rounded-md bg-[#10302c] px-5 py-2 text-sm font-bold text-white">Enregistrer l’offre</button>
        </footer>
    </form>
</dialog>

<dialog data-catalog-category-dialog class="m-auto w-[min(34rem,calc(100vw-1.5rem))] rounded-xl border border-zinc-200 bg-white p-0 text-zinc-900 shadow-2xl backdrop:bg-zinc-950/60 dark:border-zinc-700 dark:bg-zinc-950 dark:text-white">
    <form data-catalog-category-form>
        <input type="hidden" name="id">
        <header class="flex items-center justify-between border-b border-zinc-200 px-5 py-4 dark:border-zinc-800"><h2 data-category-dialog-title class="text-xl font-black">Nouvelle catégorie</h2><button type="button" data-dialog-close class="rounded-md border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-700">Fermer</button></header>
        <div class="grid gap-4 p-5">
            <label class="grid gap-1 text-sm font-semibold"><span>Nom</span><input name="name" required maxlength="190" class="rounded-md border border-zinc-300 px-3 py-2 font-normal dark:border-zinc-700 dark:bg-zinc-900"></label>
            <label class="grid gap-1 text-sm font-semibold"><span>Catégorie parente</span><select name="parent_id" data-parent-category class="rounded-md border border-zinc-300 px-3 py-2 font-normal dark:border-zinc-700 dark:bg-zinc-900"><option value="">Aucune</option></select></label>
            <label class="grid gap-1 text-sm font-semibold"><span>Description</span><textarea name="description" rows="3" maxlength="5000" class="rounded-md border border-zinc-300 px-3 py-2 font-normal dark:border-zinc-700 dark:bg-zinc-900"></textarea></label>
            <label class="grid gap-1 text-sm font-semibold"><span>Statut</span><select name="status" class="rounded-md border border-zinc-300 px-3 py-2 font-normal dark:border-zinc-700 dark:bg-zinc-900"><option value="active">Active</option><option value="draft">Brouillon</option><option value="archived">Archivée</option></select></label>
            <p data-category-form-error class="hidden text-sm font-semibold text-red-700" role="alert"></p>
        </div>
        <footer class="flex justify-end gap-2 border-t border-zinc-200 px-5 py-4 dark:border-zinc-800"><button type="button" data-dialog-close class="rounded-md border border-zinc-300 px-4 py-2 text-sm dark:border-zinc-700">Annuler</button><button type="submit" class="rounded-md bg-[#10302c] px-5 py-2 text-sm font-bold text-white">Enregistrer</button></footer>
    </form>
</dialog>
