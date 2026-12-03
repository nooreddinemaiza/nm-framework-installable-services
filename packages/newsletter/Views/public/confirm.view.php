<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="referrer" content="no-referrer">
    <meta name="csrf-token" content="<?= htmlspecialchars((string) ($csrf_token ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Newsletter</title>
    @cdn('scripts', '/dashboard/service-assets/newsletter/newsletter-token.js')
</head>
<body>
    <main id="newsletter-token-action" data-mode="<?= htmlspecialchars((string) ($mode ?? 'confirm'), ENT_QUOTES, 'UTF-8') ?>"></main>
</body>
</html>
