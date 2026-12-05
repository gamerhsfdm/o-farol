<?php
/**
 * O FAROL - Listagem por Categorias Editoriais (Layout Modernizado)
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

$slug = $_GET['slug'] ?? '';
$pdo = getDBConnection();

$categoria = null;
$noticias = [];
$total_noticias = 0;
$pagina = max(1, (int)($_GET['p'] ?? 1));
$por_pagina = 6;
$offset = ($pagina - 1) * $por_pagina;

if ($pdo && !empty($slug)) {
    try {
        $stmtCat = $pdo->prepare("SELECT * FROM categorias WHERE slug = ? AND ativo = 1 LIMIT 1");
        $stmtCat->execute([$slug]);
        $categoria = $stmtCat->fetch();

        if ($categoria) {
            $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM noticias WHERE categoria_id = ? AND status = 'publicado'");
            $stmtCount->execute([$categoria['id']]);
            $total_noticias = (int)$stmtCount->fetchColumn();

            $stmtNews = $pdo->prepare("SELECT * FROM noticias 
                                       WHERE categoria_id = ? AND status = 'publicado' 
                                       ORDER BY publicado_em DESC 
                                       LIMIT ? OFFSET ?");
            $stmtNews->bindValue(1, $categoria['id'], PDO::PARAM_INT);
            $stmtNews->bindValue(2, $por_pagina, PDO::PARAM_INT);
            $stmtNews->bindValue(3, $offset, PDO::PARAM_INT);
            $stmtNews->execute();
            $noticias = $stmtNews->fetchAll();
        }
    } catch (Exception $e) {}
}

if (!$categoria) {
    http_response_code(404);
    require_once __DIR__ . '/404.php';
    exit;
}

$page_title = $categoria['nome'];
$page_desc = $categoria['descricao'] ?? 'Reportagens e coberturas de ' . $categoria['nome'];
require_once __DIR__ . '/includes/header.php';
$total_paginas = ceil($total_noticias / $por_pagina);
?>

<main id="conteudo-principal" class="container-farol site-listing site-category">

  <!-- CABEÇALHO DA EDITORIA -->
  <header class="listing-masthead">
    <div class="listing-masthead__meta">
      <span class="tag"><?= e($categoria['nome']) ?></span>
      <span class="listing-masthead__count"><?= $total_noticias ?> <?= $total_noticias === 1 ? 'publicação' : 'publicações' ?></span>
    </div>
    <h1><?= e($categoria['nome']) ?></h1>
    <?php if (!empty($categoria['descricao'])): ?>
      <p><?= e($categoria['descricao']) ?></p>
    <?php endif; ?>
  </header>

  <!-- GRADE DE NOTÍCIAS DA CATEGORIA -->
  <?php if (!empty($noticias)): ?>
    <?php
      /* Separa o destaque principal das demais */
      $lead_cat  = ($pagina === 1) ? array_shift($noticias) : null;
      $rest_cats = $noticias;
    ?>

    <?php if ($lead_cat): ?>
      <!-- Lead full-bleed -->
      <article class="listing-lead">
        <?php if (!empty($lead_cat['imagem_capa'])): ?>
          <a href="<?= BASE_URL ?>/noticia.php?slug=<?= urlencode($lead_cat['slug']) ?>" class="listing-lead__media">
            <img src="<?= BASE_URL ?>/<?= e($lead_cat['imagem_capa']) ?>"
                 alt="<?= e($lead_cat['titulo']) ?>"<?= capa_foco_style($lead_cat['capa_foco'] ?? null) ?>
                 fetchpriority="high">
          </a>
        <?php else: ?>
          <div class="listing-lead__media" style="display:flex;align-items:center;justify-content:center;background:var(--ink);">
            <span style="font-family:var(--sans);font-size:clamp(1.2rem,2vw,2rem);font-weight:800;color:rgba(255,255,255,0.18);letter-spacing:0.08em;text-transform:uppercase;"><?= e($categoria['nome']) ?></span>
          </div>
        <?php endif; ?>
        <!-- Texto sobreposto na foto -->
        <div class="listing-lead__copy">
          <span class="tag"><?= e(category_label($categoria['nome'])) ?></span>
          <h2><a href="<?= BASE_URL ?>/noticia.php?slug=<?= urlencode($lead_cat['slug']) ?>"><?= e($lead_cat['titulo']) ?></a></h2>
          <?php if (!empty($lead_cat['subtitulo'])): ?>
            <p class="listing-lead__summary"><?= e($lead_cat['subtitulo']) ?></p>
          <?php endif; ?>
          <p class="meta">
            <time datetime="<?= date('Y-m-d', strtotime($lead_cat['publicado_em'])) ?>"><?= e((string)(format_date_ptbr($lead_cat['publicado_em'], 'j \d\e F \d\e Y') ?? date('d/m/Y', strtotime($lead_cat['publicado_em'])))) ?></time>
            <?php
              $lead_authors_q = null;
              if ($pdo) {
                try {
                  $sa = $pdo->prepare("SELECT a.nome FROM autores a JOIN noticia_autores na ON a.id = na.autor_id WHERE na.noticia_id = ? ORDER BY a.nome");
                  $sa->execute([$lead_cat['id']]);
                  $lead_names = $sa->fetchAll(PDO::FETCH_COLUMN);
                  if ($lead_names) $lead_authors_q = implode(', ', $lead_names);
                } catch (Exception $e) {}
              }
            ?>
            <?php if ($lead_authors_q): ?><span>Por <?= e($lead_authors_q) ?></span><?php endif; ?>
          </p>
        </div>
      </article>
    <?php endif; ?>

    <!-- Lista de demais notícias -->
    <?php if ($rest_cats): ?>
    <div class="listing-grid">
      <?php foreach ($rest_cats as $item): ?>
        <?php
          $has_img = !empty($item['imagem_capa']);
          $card_class = $has_img ? 'news-card news-card--with-img' : 'news-card';
        ?>
        <article class="<?= $card_class ?>">
          <div>
            <?php if (!empty($item['chapeu'])): ?><span class="tag" style="margin-bottom:.6rem;display:inline-flex;"><?= e($item['chapeu']) ?></span><?php endif; ?>
            <h2><a href="<?= BASE_URL ?>/noticia.php?slug=<?= urlencode($item['slug']) ?>"><?= e($item['titulo']) ?></a></h2>
            <?php if (!empty($item['subtitulo'])): ?>
              <p class="news-card__summary"><?= e($item['subtitulo']) ?></p>
            <?php endif; ?>
            <p class="meta">
              <time datetime="<?= date('Y-m-d', strtotime($item['publicado_em'])) ?>"><?= e((string)(format_date_ptbr($item['publicado_em'], 'd M Y') ?? date('d/m/Y', strtotime($item['publicado_em'])))) ?></time>
            </p>
          </div>
          <?php if ($has_img): ?>
            <div class="news-card__thumb">
              <img src="<?= BASE_URL ?>/<?= e($item['imagem_capa']) ?>" alt="<?= e($item['titulo']) ?>" loading="lazy" decoding="async"<?= capa_foco_style($item['capa_foco'] ?? null) ?>>
            </div>
          <?php else: ?>
            <div class="news-card__no-img"><?= e(category_label($categoria['nome'])) ?></div>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- PAGINAÇÃO MODERNA -->
    <?php if ($total_paginas > 1): ?>
      <nav class="mt-10 flex justify-center items-center gap-2" aria-label="Paginação">
        <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
          <a href="<?= BASE_URL ?>/categoria.php?slug=<?= urlencode($slug) ?>&p=<?= $i ?>"
             class="btn <?= $i === $pagina ? 'btn--primary' : 'btn--outline' ?>"
             style="min-height:2.25rem;padding-inline:.8rem;font-size:.8125rem;"
             <?= $i === $pagina ? 'aria-current="page"' : '' ?>>
            <?= $i ?>
          </a>
        <?php endfor; ?>
      </nav>
    <?php endif; ?>

  <?php else: ?>
    <div class="home-empty" style="margin-block:2.5rem 4rem;">
      <h2 style="font-size:1.35rem;">Nenhuma reportagem publicada aqui ainda.</h2>
      <p>Em breve, as matérias desta editoria aparecerão aqui.</p>
      <a href="<?= BASE_URL ?>/index.php" class="btn btn--primary" style="margin-top:1.25rem;">Voltar para a capa</a>
    </div>
  <?php endif; ?>

</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
