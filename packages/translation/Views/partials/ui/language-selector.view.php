<form method="post" action="/locale" class="inline-flex items-center">
  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($translation_csrf_token ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
  <input type="hidden" name="return_to" value="<?= htmlspecialchars((string) ($locale_return_to ?? '/'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
  <label class="sr-only" for="translation-language">Langue</label>
  <select id="translation-language" name="locale" aria-label="Choisir la langue"
    class="min-h-10 rounded-lg border border-slate-300 bg-transparent px-2 py-1 text-sm dark:border-slate-700"
    onchange="this.form.submit()">
    <?php foreach (($available_locales ?? []) as $code => $label): ?>
      <option value="<?= htmlspecialchars((string) $code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
        <?= ($locale ?? '') === $code ? 'selected' : '' ?>>
        <?= htmlspecialchars((string) $label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
      </option>
    <?php endforeach; ?>
  </select>
</form>
