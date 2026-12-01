<?php
/**
 * O FAROL - Feed RSS 2.0 (/feed.xml): as 30 matérias publicadas mais recentes.
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/rss+xml; charset=UTF-8');
header('Cache-Control: public, max-age=600');

function rss_x(string $t): string
{
    return htmlspecialchars($t, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

$settings = get_site_settings();
$pdo = getDBConnection();
$itens = [];
if ($pdo) {
    try {
        $itens = $pdo->query(
            "SELECT n.titulo, n.subtitulo, n.meta_description, n.slug, n.imagem_capa, n.publicado_em, c.nome AS categoria
             FROM noticias n JOIN categorias c ON c.id = n.categoria_id
             WHERE n.status = 'publicado' AND n.slug <> ''
             ORDER BY n.publicado_em DESC LIMIT 30"
        )->fetchAll();
    } catch (Throwable $e) {
        error_log('[O Farol] rss: ' . $e->getMessage());
    }
}

$nome = (string)($settings['site_nome'] ?? 'O FAROL');
$desc = (string)($settings['site_descricao'] ?? 'Jornal escolar');
$ultima = !empty($itens[0]['publicado_em']) ? strtotime((string)$itens[0]['publicado_em']) : time();

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
  <channel>
    <title><?= rss_x($nome) ?></title>
    <link><?= rss_x(BASE_URL . '/') ?></link>
    <description><?= rss_x($desc) ?></description>
    <language>pt-BR</language>
    <lastBuildDate><?= date(DATE_RSS, $ultima) ?></lastBuildDate>
    <atom:link href="<?= rss_x(BASE_URL . '/feed.xml') ?>" rel="self" type="application/rss+xml"/>
<?php foreach ($itens as $n):
    $url = BASE_URL . '/noticia/' . rawurlencode((string)$n['slug']);
    $resumo = trim((string)($n['meta_description'] ?: $n['subtitulo']));
    $img = trim((string)($n['imagem_capa'] ?? ''));
    $imgUrl = $img === '' ? '' : ((str_starts_with($img, 'http://') || str_starts_with($img, 'https://')) ? $img : BASE_URL . '/' . ltrim($img, '/'));
    $html = ($imgUrl !== '' ? '<p><img src="' . htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8') . '" alt=""></p>' : '')
          . '<p>' . htmlspecialchars($resumo, ENT_QUOTES, 'UTF-8') . '</p>';
?>
    <item>
      <title><?= rss_x((string)$n['titulo']) ?></title>
      <link><?= rss_x($url) ?></link>
      <guid isPermaLink="true"><?= rss_x($url) ?></guid>
      <pubDate><?= date(DATE_RSS, strtotime((string)$n['publicado_em'])) ?></pubDate>
      <category><?= rss_x((string)$n['categoria']) ?></category>
      <description><![CDATA[<?= str_replace(']]>', ']]&gt;', $html) ?>]]></description>
    </item>
<?php endforeach; ?>
  </channel>
</rss>