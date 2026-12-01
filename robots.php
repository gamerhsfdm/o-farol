<?php
/**
 * O FAROL - robots.txt dinâmico (/robots.txt): bloqueia o painel e aponta o sitemap.
 */
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';

header('Content-Type: text/plain; charset=UTF-8');
$base = rtrim((string)(parse_url(BASE_URL, PHP_URL_PATH) ?? ''), '/');

echo "User-agent: *\n";
echo "Disallow: {$base}/admin/\n";
echo "Disallow: {$base}/api/\n";
echo "Disallow: {$base}/cron/\n";
echo "Disallow: {$base}/busca.php\n";
echo "Allow: {$base}/\n\n";
echo 'Sitemap: ' . BASE_URL . "/sitemap.xml\n";