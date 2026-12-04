<?php
$columns = [
    ['key' => 'id', 'label' => 'ID', 'sortable' => true, 'type' => 'number', 'width' => '5rem'],
    ['key' => 'name', 'label' => 'Abonné', 'sortable' => true],
    ['key' => 'email', 'label' => 'Adresse e-mail', 'sortable' => false],
    ['key' => 'status', 'label' => 'Statut', 'sortable' => false],
    ['key' => 'category', 'label' => 'Catégorie', 'sortable' => false],
    ['key' => 'created_at', 'label' => 'Inscrit le', 'sortable' => true, 'type' => 'datetime'],
    ['key' => 'actions', 'label' => 'Actions', 'sortable' => false, 'align' => 'right'],
];
$button = 'inline-flex min-h-10 items-center justify-center rounded-lg border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800';
$menu = 'flex w-full items-center rounded px-3 py-2 text-left text-sm text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800';
?>
@cdn('scripts', '/dashboard/service-assets/newsletter/newsletter-management.js')
@cdn('scripts', '/dashboard/service-assets/newsletter/newsletter-configuration.js')
<main class="mx-auto max-w-7xl px-4 py-8">
    <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-teal-700 dark:text-teal-300">Audience</p>
            <h1 class="mt-1 text-3xl font-semibold tracking-tight text-slate-950 dark:text-white">Newsletter</h1>
            <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">Abonnements, catégories et messages de bienvenue.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <p class="mr-2 text-sm text-slate-500"><strong class="tabular-nums text-slate-900 dark:text-white" x-text="$store.newsletter.totalItems"><?= (int) ($subscribers_count ?? 0) ?></strong> abonné(s)</p>
            <button type="button" data-newsletter-categories class="<?= $button ?>">Catégories</button>
            <button type="button" data-newsletter-config class="<?= $button ?>">Configuration</button>
        </div>
    </header>

    <section class="rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-end gap-3 border-b border-slate-200 p-4 dark:border-slate-800">
            <label class="min-w-52 text-sm font-medium text-slate-700 dark:text-slate-300">
                Statut
                <select data-newsletter-status x-model="$store.newsletter.filters.status"
                    @change="$store.newsletter.applyFilters()"
                    class="mt-1 block min-h-10 w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    <option value="">Tous les statuts</option>
                    <option value="active">Actifs</option>
                    <option value="unsubscribed">Désinscrits</option>
                    <option value="pending">En attente (anciens)</option>
                </select>
            </label>
            <label class="min-w-52 text-sm font-medium text-slate-700 dark:text-slate-300">
                Catégorie
                <select data-newsletter-category-filter x-model="$store.newsletter.filters.category_id"
                    @change="$store.newsletter.applyFilters()"
                    class="mt-1 block min-h-10 w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    <option value="">Toutes les catégories</option>
                    <option value="none">Sans catégorie</option>
                    <template x-for="category in $store.newsletter.categories" :key="category.id">
                        <option :value="String(category.id)" x-text="category.name"></option>
                    </template>
                </select>
            </label>
        </div>

        <x-table id="newsletter-subscribers-table" variant="plain" store="newsletter"
            store-rows-key="rows" store-total-key="totalItems" store-loading-key="loading"
            store-query-method="query" store-autoload :columns="$columns" searchable sortable selectable
            :page-size="25" :page-sizes="[10, 25, 50, 100]" empty-message="Aucun abonné"
            no-results-message="Aucun abonné ne correspond à ces filtres">
            <x-slot:actions>
                <button type="button" class="<?= $button ?>"
                    @click="$store.newsletter.refresh()">Actualiser</button>
                <button type="button" data-newsletter-send class="<?= $button ?>">Nouvel envoi</button>
            </x-slot:actions>
            <x-slot:bulk>
                <span><strong x-text="selectedCount"></strong> sélectionné(s)</span>
                <button type="button" class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    @click="$store.newsletter.bulk('notify', selectedRows.map(row => row.id))">Envoyer un remerciement</button>
                <select x-model="$store.newsletter.bulkCategoryId" aria-label="Catégorie à attribuer"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                    <option value="">Choisir une catégorie</option>
                    <template x-for="category in $store.newsletter.categories" :key="category.id">
                        <option :value="String(category.id)" x-text="category.name"></option>
                    </template>
                </select>
                <button type="button" class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    @click="$store.newsletter.bulk('categorize', selectedRows.map(row => row.id))">Catégoriser</button>
                <button type="button" class="rounded-lg border border-amber-300 px-3 py-2 text-sm text-amber-800 dark:text-amber-300"
                    @click="$store.newsletter.bulk('deactivate', selectedRows.map(row => row.id))">Désactiver</button>
                <button type="button" class="rounded-lg border border-red-300 px-3 py-2 text-sm text-red-700 dark:text-red-300"
                    @click="$store.newsletter.bulk('delete', selectedRows.map(row => row.id))">Supprimer</button>
            </x-slot:bulk>
            <x-slot:cell-name>
                <span class="font-medium text-slate-900 dark:text-white" x-text="row.name || '—'"></span>
            </x-slot:cell-name>
            <x-slot:cell-email>
                <span class="break-all" x-text="row.email"></span>
            </x-slot:cell-email>
            <x-slot:cell-status>
                <span class="rounded-full px-2.5 py-1 text-xs font-semibold"
                    :class="$store.newsletter.statusClass(row.status)"
                    x-text="$store.newsletter.statusLabel(row.status)"></span>
            </x-slot:cell-status>
            <x-slot:cell-category>
                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs text-slate-700 dark:bg-slate-800 dark:text-slate-300"
                    x-text="row.category || 'Sans catégorie'"></span>
            </x-slot:cell-category>
            <x-slot:cell-actions>
                <x-action-menu>
                    <button type="button" role="menuitem" class="<?= $menu ?>"
                        @click="$store.newsletter.notify(row.id)">Envoyer un remerciement</button>
                    <template x-for="category in $store.newsletter.categories" :key="category.id">
                        <button type="button" role="menuitem" class="<?= $menu ?>"
                            @click="$store.newsletter.assign(row.id, category.id)"
                            x-text="`Classer : ${category.name}`"></button>
                    </template>
                    <button type="button" role="menuitem" class="<?= $menu ?>"
                        @click="$store.newsletter.deactivate(row.id)">Désactiver</button>
                    <button type="button" role="menuitem"
                        class="flex w-full items-center rounded px-3 py-2 text-left text-sm text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-500/10"
                        @click="$store.newsletter.remove(row.id)">Supprimer</button>
                </x-action-menu>
            </x-slot:cell-actions>
        </x-table>
    </section>

    <dialog data-newsletter-categories-dialog aria-labelledby="newsletter-categories-title"
        class="m-auto max-h-[85vh] w-[calc(100%-2rem)] max-w-xl overflow-y-auto rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/60 dark:bg-slate-900 dark:text-slate-100">
        <div class="space-y-5 p-5 sm:p-6">
            <header class="flex items-start justify-between gap-4">
                <div>
                    <h2 id="newsletter-categories-title" class="text-xl font-semibold">Catégories d’abonnés</h2>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Créez vos segments, par exemple VIP ou Actualités.</p>
                </div>
                <button type="button" data-newsletter-categories-close class="<?= $button ?>" aria-label="Fermer">×</button>
            </header>
            <form data-newsletter-category-form class="flex flex-wrap gap-2">
                <input type="hidden" name="id">
                <label class="sr-only" for="newsletter-category-name">Nom de la catégorie</label>
                <input id="newsletter-category-name" name="name" required minlength="2" maxlength="60"
                    placeholder="Nom de catégorie" class="min-h-10 min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950">
                <button type="submit" class="min-h-10 rounded-lg bg-teal-700 px-4 text-sm font-semibold text-white hover:bg-teal-800">Enregistrer</button>
                <button type="button" data-newsletter-category-cancel hidden class="<?= $button ?>">Annuler</button>
            </form>
            <ul data-newsletter-category-list class="divide-y divide-slate-200 dark:divide-slate-800" aria-live="polite"></ul>
        </div>
    </dialog>
</main>
