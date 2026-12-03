@cdn('scripts', '/dashboard/service-assets/newsletter/newsletter-management.js')
@cdn('scripts', '/dashboard/service-assets/newsletter/newsletter-configuration.js')
<main class="mx-auto max-w-7xl px-4 py-6">
    <header class="mb-6 flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-semibold">Newsletter</h1>
            <p class="mt-1 text-sm text-slate-500">Gestion des abonnements et des envois</p>
        </div>
        <button type="button" data-newsletter-config class="min-h-11 rounded-lg border px-4 text-sm font-medium">Configuration</button>
    </header>
    <section class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <div class="mb-4 flex gap-3">
            <input type="search" data-newsletter-search placeholder="Rechercher" class="min-h-11 rounded-lg border px-3">
            <select data-newsletter-status class="min-h-11 rounded-lg border px-3">
                <option value="">Tous les statuts</option>
                <option value="pending">En attente</option>
                <option value="active">Actifs</option>
                <option value="unsubscribed">Désinscrits</option>
            </select>
            <button type="button" data-newsletter-send class="min-h-11 rounded-lg bg-indigo-600 px-4 text-sm font-semibold text-white">Nouvel envoi</button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr><th class="p-3">Statut</th><th class="p-3">Confirmation</th><th class="p-3">Consentement</th><th class="p-3">Actions</th></tr></thead>
                <tbody data-newsletter-rows></tbody>
            </table>
        </div>
    </section>
</main>
