<?php
$configuration = app()->get(\NM\Services\Translation\Services\TranslationConfigurationStore::class)->values();
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$locales = array_filter(
    $configuration['locales'],
    static fn(array $definition): bool => ($definition['active'] ?? false) === true,
);
?>
<dialog id="translation-service-configuration" data-service-configuration="translation"
    aria-labelledby="translation-configuration-title"
    class="m-auto max-h-[92vh] w-[min(48rem,calc(100vw-1.5rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/60 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
    <form method="post" action="/dashboard/settings/services/translation" class="flex max-h-[92vh] flex-col">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token ?? '') ?>">
        <header class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4 dark:border-slate-800 sm:px-7">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-teal-700 dark:text-teal-300">Service indépendant</p>
                <h2 id="translation-configuration-title" class="mt-1 text-2xl font-black">Langues et configuration</h2>
                <p class="mt-1 text-sm text-slate-500">Choisissez la langue du site et le repli utilisé quand une traduction manque.</p>
            </div>
            <button type="button" aria-label="Fermer la configuration" onclick="this.closest('dialog').close()"
                class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-700">Fermer</button>
        </header>
        <div class="space-y-5 overflow-y-auto px-5 py-5 sm:px-7">
            <label class="grid gap-1 text-sm font-semibold">
                <span>Langue par défaut</span>
                <select name="default_locale" required
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950">
                    <?php foreach ($locales as $code => $definition): ?>
                        <?php $label = $definition['native_name'] ?? $definition['name'] ?? $code; ?>
                        <option value="<?= $escape($code) ?>"<?= $configuration['default_locale'] === $code ? ' selected' : '' ?>>
                            <?= $escape($label) ?> (<?= $escape($code) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="text-xs font-normal text-slate-500">La variable d’environnement APP_LOCALE, si elle est définie, reste prioritaire.</span>
            </label>
            <label class="grid gap-1 text-sm font-semibold">
                <span>Langue de repli</span>
                <select name="fallback_locale" required
                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-950">
                    <?php foreach ($locales as $code => $definition): ?>
                        <?php $label = $definition['native_name'] ?? $definition['name'] ?? $code; ?>
                        <option value="<?= $escape($code) ?>"<?= $configuration['fallback_locale'] === $code ? ' selected' : '' ?>>
                            <?= $escape($label) ?> (<?= $escape($code) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <section class="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                <h3 class="font-bold">Langues disponibles</h3>
                <ul class="mt-3 divide-y divide-slate-200 dark:divide-slate-700">
                    <?php foreach ($locales as $code => $definition): ?>
                        <li class="flex items-center justify-between gap-3 py-2 text-sm">
                            <span><?= $escape($definition['native_name'] ?? $definition['name'] ?? $code) ?></span>
                            <span class="text-slate-500"><?= $escape($code) ?> · <?= ($definition['direction'] ?? 'ltr') === 'rtl' ? 'RTL' : 'LTR' ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                Les catalogues fournis par les services actifs apparaissent sous leur namespace dans l’API de traduction.
                L’édition des textes depuis le tableau de bord n’est pas encore disponible.
            </p>
        </div>
        <footer class="flex justify-end gap-2 border-t border-slate-200 px-5 py-4 dark:border-slate-800 sm:px-7">
            <button type="button" onclick="this.closest('dialog').close()"
                class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700">Annuler</button>
            <button type="submit"
                class="rounded-lg bg-teal-800 px-5 py-2 text-sm font-bold text-white hover:bg-teal-700 dark:bg-teal-600 dark:hover:bg-teal-500">Enregistrer</button>
        </footer>
    </form>
</dialog>
