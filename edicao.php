<?php
/**
 * O FAROL - Leitura de Edição Digital / Dossiê (Portal Público)
 */
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';

$pdo = getDBConnection();
$edicao_id = (int)($_GET['id'] ?? 0);
$edicao = null;
$noticias = [];

if ($pdo && $edicao_id > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM edicoes WHERE id = ? LIMIT 1");
        $stmt->execute([$edicao_id]);
        $edicao = $stmt->fetch();

        if ($edicao) {
            $stmtN = $pdo->prepare("
                SELECT n.id, n.titulo, n.subtitulo, n.slug, n.chapeu, n.imagem_capa, n.capa_foco, n.tempo_leitura, n.publicado_em,
                       c.nome AS categoria_nome, c.slug AS categoria_slug
                FROM noticias n
                LEFT JOIN categorias c ON c.id = n.categoria_id
                WHERE n.edicao_id = ? AND n.status = 'publicado'
                ORDER BY n.ordem_home ASC, n.publicado_em DESC
            ");
            $stmtN->execute([$edicao_id]);
            $noticias = $stmtN->fetchAll();
        }
    } catch (Throwable $e) {
        $edicao = null;
    }
}

if (!$edicao) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

$page_title = 'Edição Nº ' . (int)$edicao['numero'] . ': ' . (string)$edicao['titulo'] . ' — O Farol';
$page_description = (string)($edicao['descricao'] ?: 'Leia as reportagens desta edição especial do jornal escolar O Farol.');
$current_page = 'edicoes.php';
require_once __DIR__ . '/includes/header.php';
?>

<main class="container-farol" style="padding-top:32px;padding-bottom:64px;">
  <nav aria-label="Breadcrumb" style="font-size:.8125rem;color:var(--muted,#64748b);margin-bottom:16px;">
    <a href="<?= BASE_URL ?>/index.php" style="color:inherit;text-decoration:none;">Início</a>
    <span style="margin:0 6px;">/</span>
    <a href="<?= BASE_URL ?>/edicoes.php" style="color:inherit;text-decoration:none;">Edições &amp; Dossiês</a>
    <span style="margin:0 6px;">/</span>
    <span>Edição Nº <?= (int)$edicao['numero'] ?></span>
  </nav>

  <header style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:28px;align-items:center;padding-bottom:32px;margin-bottom:32px;border-bottom:1px solid var(--line,#e2e8f0);">
    <div>
      <span style="display:inline-block;font-size:.75rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--brand,#0e3a4b);margin-bottom:8px;">
        Edição Nº <?= (int)$edicao['numero'] ?> · <?= e((string)$edicao['mes_ano']) ?>
      </span>
      <h1 style="font-family:var(--font-serif,Georgia,serif);font-size:clamp(1.75rem,3vw,2.5rem);line-height:1.15;margin:0 0 12px;"><?= e((string)$edicao['titulo']) ?></h1>
      <?php if (!empty($edicao['descricao'])): ?>
        <p style="color:var(--ink-2,#334155);line-height:1.6;margin:0 0 12px;"><?= e((string)$edicao['descricao']) ?></p>
      <?php endif; ?>
      <div style="font-size:.875rem;color:var(--muted,#64748b);"><?= count($noticias) ?> reportagem(ns) nesta edição</div>
    </div>
    <div style="border-radius:12px;overflow:hidden;aspect-ratio:16/10;background:#0f172a;">
      <img src="<?= e(media_url((string)($edicao['capa_url'] ?? 'assets/images/hero-premiacao.jpg'))) ?>"
           alt="<?= e((string)$edicao['titulo']) ?>"
           style="width:100%;height:100%;object-fit:cover;display:block;">
    </div>
  </header>

  <?php if (empty($noticias)): ?>
    <div style="padding:48px 24px;text-align:center;border:1px dashed var(--line,#cbd5e1);border-radius:12px;color:var(--muted,#64748b);">
      Ainda não há reportagens publicadas nesta edição.
    </div>
  <?php else: ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:24px;">
      <?php foreach ($noticias as $n): ?>
        <article style="border:1px solid var(--line,#e2e8f0);border-radius:12px;overflow:hidden;background:var(--surface,#fff);display:flex;flex-direction:column;">
          <?php if (!empty($n['imagem_capa'])): ?>
            <a href="<?= BASE_URL ?>/noticia.php?slug=<?= urlencode((string)$n['slug']) ?>" style="display:block;aspect-ratio:16/10;background:#0f172a;overflow:hidden;">
              <img src="<?= e(media_url((string)$n['imagem_capa'])) ?>" alt="<?= e((string)$n['titulo']) ?>" style="width:100%;height:100%;object-fit:cover;display:block;<?= e(preg_match('/^\d{1,3}%\s+\d{1,3}%$/', (string)($n['capa_foco'] ?? '')) ? 'object-position:' . $n['capa_foco'] . ';' : '') ?>">
            </a>
          <?php endif; ?>
          <div style="padding:16px;flex:1;display:flex;flex-direction:column;">
            <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--brand,#0e3a4b);margin-bottom:6px;">
              <?= e((string)($n['chapeu'] ?: ($n['categoria_nome'] ?? 'Reportagem'))) ?>
            </div>
            <h2 style="font-family:var(--font-serif,Georgia,serif);font-size:1.1875rem;line-height:1.25;margin:0 0 8px;">
              <a href="<?= BASE_URL ?>/noticia.php?slug=<?= urlencode((string)$n['slug']) ?>" style="color:inherit;text-decoration:none;"><?= e((string)$n['titulo']) ?></a>
            </h2>
            <?php if (!empty($n['subtitulo'])): ?>
              <p style="font-size:.875rem;color:var(--muted,#64748b);line-height:1.5;margin:0 0 12px;flex:1;"><?= e(mb_strimwidth((string)$n['subtitulo'], 0, 140, '…')) ?></p>
            <?php endif; ?>
            <div style="font-size:.75rem;color:var(--muted,#64748b);">
              <?= (int)($n['tempo_leitura'] ?: 3) ?> min de leitura
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
