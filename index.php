<?php

declare(strict_types=1);

$frontendIndex = __DIR__ . '/frontend/index.html';
$html = file_get_contents($frontendIndex);

if ($html === false) {
    http_response_code(500);
    exit('Halaman FoodHub tidak dapat dimuat.');
}

$html = preg_replace(
    '/<head(\s[^>]*)?>/i',
    '$0' . "\n  <base href=\"/frontend/\">",
    $html,
    1,
    $replacementCount
);

if ($replacementCount !== 1) {
    http_response_code(500);
    exit('Struktur halaman FoodHub tidak valid.');
}

header('Content-Type: text/html; charset=utf-8');
echo $html;
