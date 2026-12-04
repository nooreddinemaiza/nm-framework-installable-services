<?php

declare(strict_types=1);

use NM\Services\InventoryService\Support\RichTextSanitizer;

require dirname(__DIR__) . '/src/Support/RichTextSanitizer.php';

$input = '<p>Texte <strong>mis en forme</strong></p>'
    . '<script>alert("injection")</script>'
    . '<img src="/image.jpg" onerror="alert(1)">'
    . '<a href="javascript:alert(2)" onclick="alert(3)">Lien</a>';
$output = RichTextSanitizer::sanitize($input);

foreach (['<p>', '<strong>mis en forme</strong>', '<img src="/image.jpg">', '<a>Lien</a>'] as $expected) {
    if (!str_contains($output, $expected)) {
        throw new RuntimeException("La description assainie ne contient pas le fragment attendu : {$expected}");
    }
}

foreach (['<script', 'alert(', 'onerror=', 'onclick=', 'javascript:'] as $forbidden) {
    if (str_contains($output, $forbidden)) {
        throw new RuntimeException("La description assainie contient du contenu interdit : {$forbidden}");
    }
}

if (!RichTextSanitizer::hasContent($output)) {
    throw new RuntimeException('Le texte riche valide doit être reconnu comme contenu.');
}

echo "Inventory public-description sanitizer: OK\n";
