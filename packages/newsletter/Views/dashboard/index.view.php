@cdn('scripts', '/dashboard/service-assets/newsletter/newsletter-management.js')
@cdn('scripts', '/dashboard/service-assets/newsletter/newsletter-configuration.js')
<main class="mx-auto max-w-7xl px-4 py-6">
    <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold">Newsletter</h1>
            <p class="mt-1 text-sm text-slate-500">Gestion des abonnements et des envois</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <p class="text-sm text-slate-500"><strong class="text-slate-900 dark:text-white"><?= (int) ($subscribers_count ?? 0) ?></strong> inscription(s)</p>
            <button type="button" data-newsletter-config class="min-h-11 rounded-lg border border-slate-300 px-4 text-sm font-semibold dark:border-slate-700">Configuration</button>
        </div>
    </header>
    <section class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <div class="mb-4 flex flex-wrap gap-3">
            <label class="sr-only" for="newsletter-search">Rechercher par adresse e-mail</label>
            <input id="newsletter-search" type="search" data-newsletter-search placeholder="Rechercher une adresse e-mail" class="min-h-11 min-w-56 flex-1 rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950">
            <label class="sr-only" for="newsletter-status">Filtrer par statut</label>
            <select id="newsletter-status" data-newsletter-status class="min-h-11 rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950">
                <option value="">Tous les statuts</option>
                <option value="pending">En attente</option>
                <option value="active">Actifs</option>
                <option value="unsubscribed">Désinscrits</option>
            </select>
            <button type="button" data-newsletter-send class="min-h-11 rounded-lg bg-indigo-600 px-4 text-sm font-semibold text-white hover:bg-indigo-700">Nouvel envoi</button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr class="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500 dark:border-slate-800">
                    <th scope="col" class="p-3">Adresse e-mail</th>
                    <th scope="col" class="p-3">Statut</th>
                    <th scope="col" class="p-3">Confirmation</th>
                    <th scope="col" class="p-3">Consentement</th>
                    <th scope="col" class="p-3">Actions</th>
                </tr></thead>
                <tbody data-newsletter-rows>
                    <tr><td colspan="5" class="p-6 text-center text-slate-500">Chargement des inscriptions…</td></tr>
                </tbody>
            </table>
        </div>
    </section>
</main>
