<?php
/**
 * O FAROL - Sitemap XML (/sitemap.xml)
 * Lista a página inicial, as editorias ativas e todas as matérias publicadas.
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/xml; charset=UTF-8');
header('Cache-Control: public, max-age=900');

$pdo = getDBConnection();
$urls = [['loc' => BASE_URL . '/', 'lastmod' => date('c'), 'freq' => 'hourly', 'prio' => '1.0']];

if ($pdo) {
    try {
        foreach ($pdo->query("SELECT slug FROM categorias WHERE ativo = 1 ORDER BY nome ASC")->fetchAll() as $c) {
            $urls[] = ['loc' => BASE_URL . '/categoria/' . rawurlencode((string)$c['slug']), 'lastmod' => null, 'freq' => 'daily', 'prio' => '0.6'];
        }
        $st = $pdo->query("SELECT slug, publicado_em, atualizado_em FROM noticias WHERE status = 'publicado' AND slug <> '' ORDER BY publicado_em DESC LIMIT 5000");
        foreach ($st->fetchAll() as $n) {
            $ref = $n['atualizado_em'] ?: $n['publicado_em'];
            $urls[] = [
                'loc' => BASE_URL . '/noticia/' . rawurlencode((string)$n['slug']),
                'lastmod' => $ref ? date('c', strtotime((string)$ref)) : null,
                'freq' => 'monthly',
                'prio' => '0.8',
            ];
        }
    } catch (Throwable $e) {
        error_log('[O Farol] sitemap: ' . $e->getMessage());
    }
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo "  <url>\n    <loc>" . htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
    if (!empty($u['lastmod'])) {
        echo '    <lastmod>' . $u['lastmod'] . "</lastmod>\n";
    }
    echo '    <changefreq>' . $u['freq'] . "</changefreq>\n    <priority>" . $u['prio'] . "</priority>\n  </url>\n";
}
echo "</urlset>\n";