@cdn('scripts', '/dashboard/service-assets/newsletter/newsletter-configuration.js')
<dialog id="newsletter-service-configuration" data-newsletter-settings-dialog
    data-service-configuration="newsletter"
    aria-labelledby="newsletter-service-configuration-title"
    class="m-auto max-h-[92vh] w-[min(42rem,calc(100vw-1.5rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/60 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
    <form method="post" action="/dashboard/newsletter/configuration" data-newsletter-settings-form
        class="flex max-h-[92vh] flex-col">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrf_token ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <header class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4 dark:border-slate-800 sm:px-7">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-indigo-700 dark:text-indigo-300">Service indépendant</p>
                <h2 id="newsletter-service-configuration-title" class="mt-1 text-2xl font-black">Configuration de la newsletter</h2>
                <p class="mt-1 text-sm text-slate-500">Choisissez les pages et les limites d’abonnement.</p>
            </div>
            <button type="button" data-newsletter-settings-close aria-label="Fermer"
                class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-700">Fermer</button>
        </header>
        <div class="space-y-5 overflow-y-auto px-5 py-5 sm:px-7">
            <fieldset>
                <legend class="font-bold">Pages d’affichage</legend>
                <div data-newsletter-pages class="mt-3 grid gap-3 sm:grid-cols-2"></div>
            </fieldset>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="grid gap-1 text-sm font-semibold">
                    <span>Expiration confirmation (heures)</span>
                    <input type="number" name="confirmation_ttl_hours" min="1" max="168" required
                        class="rounded-lg border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-950">
                </label>
                <label class="grid gap-1 text-sm font-semibold">
                    <span>Expiration désinscription (heures)</span>
                    <input type="number" name="unsubscribe_ttl_hours" min="24" max="8760" required
                        class="rounded-lg border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-950">
                </label>
                <label class="grid gap-1 text-sm font-semibold">
                    <span>Limite par IP / heure</span>
                    <input type="number" name="ip_limit_per_hour" min="1" max="100" required
                        class="rounded-lg border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-950">
                </label>
                <label class="grid gap-1 text-sm font-semibold">
                    <span>Limite par adresse / heure</span>
                    <input type="number" name="email_limit_per_hour" min="1" max="100" required
                        class="rounded-lg border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-950">
                </label>
            </div>
        </div>
        <footer class="flex justify-end gap-2 border-t border-slate-200 px-5 py-4 dark:border-slate-800 sm:px-7">
            <button type="button" data-newsletter-settings-close
                class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700">Annuler</button>
            <button type="submit"
                class="rounded-lg bg-indigo-600 px-5 py-2 text-sm font-bold text-white hover:bg-indigo-700 disabled:opacity-60">Enregistrer</button>
        </footer>
    </form>
</dialog>
