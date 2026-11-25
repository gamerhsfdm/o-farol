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

<main id="conteudo-principal" class="container-farol py-8 site-listing site-category">
  
  <!-- CABEÇALHO DA SEÇÃO / EDITORIA -->
  <header class="listing-masthead mb-8">
    <div class="flex items-center gap-3 mb-2">
      <span class="editorial-badge badge-crimson">Editoria</span>
      <span class="text-xs text-[#64748b] font-medium"><?= $total_noticias ?> <?= $total_noticias === 1 ? 'publicação' : 'publicações' ?></span>
    </div>
    <h1 class="font-bold text-[#0f172a]">
      <?= e($categoria['nome']) ?>
    </h1>
    <?php if (!empty($categoria['descricao'])): ?>
      <p class="text-sm sm:text-base text-[#475569] mt-2.5 max-w-3xl leading-relaxed">
        <?= e($categoria['descricao']) ?>
      </p>
    <?php endif; ?>
  </header>

  <!-- GRADE DE NOTÍCIAS DA CATEGORIA -->
  <?php if (!empty($noticias)): ?>
    <?php
      $lead_cat = ($pagina === 1 && count($noticias) > 1) ? array_shift($noticias) : null;
    ?>
    <?php if ($lead_cat): ?>
      <article class="listing-lead relative">
        <a href="<?= BASE_URL ?>/noticia.php?slug=<?= urlencode($lead_cat['slug']) ?>" class="listing-lead__media block">
          <?php if (!empty($lead_cat['imagem_capa'])): ?>
            <img src="<?= BASE_URL ?>/<?= e($lead_cat['imagem_capa']) ?>" alt="<?= e($lead_cat['titulo']) ?>">
          <?php else: ?>
            <div class="w-full h-full bg-[#f0ebe1] flex items-center justify-center text-[#8a1c27] font-headline italic text-lg p-6 text-center">
              <?= e($categoria['nome']) ?>
            </div>
          <?php endif; ?>
        </a>
        <div>
          <?php if (!empty($lead_cat['chapeu'])): ?>
            <span class="editorial-badge badge-crimson"><?= e($lead_cat['chapeu']) ?></span>
          <?php endif; ?>
          <h2 class="font-headline font-bold text-[#1e1a18]">
            <a href="<?= BASE_URL ?>/noticia.php?slug=<?= urlencode($lead_cat['slug']) ?>">
              <?= e($lead_cat['titulo']) ?>
            </a>
          </h2>
          <?php if (!empty($lead_cat['subtitulo'])): ?>
            <p class="font-editorial-body text-base text-[#4b443f] leading-relaxed mb-4">
              <?= e($lead_cat['subtitulo']) ?>
            </p>
          <?php endif; ?>
          <p class="meta">
            <time datetime="<?= date('Y-m-d', strtotime($lead_cat['publicado_em'])) ?>"><?= e((string)(format_date_ptbr($lead_cat['publicado_em'], 'j \d\e F \d\e Y') ?? date('d/m/Y', strtotime($lead_cat['publicado_em'])))) ?></time>
            <span>Ler reportagem &rarr;</span>
          </p>
        </div>
      </article>
    <?php endif; ?>

    <div class="listing-grid grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-x-8 gap-y-10">
      <?php foreach ($noticias as $item): ?>
        <article class="news-card flex flex-col justify-between">
          <div>
            <?php if (!empty($item['imagem_capa'])): ?>
              <div class="img-zoom-wrapper mb-4">
                <a href="<?= BASE_URL ?>/noticia.php?slug=<?= urlencode($item['slug']) ?>">
                  <img src="<?= BASE_URL ?>/<?= e($item['imagem_capa']) ?>" 
                       alt="<?= e($item['titulo']) ?>" 
                       class="w-full object-cover" loading="lazy" decoding="async">
                </a>
              </div>
            <?php else: ?>
              <div class="w-full h-36 bg-[#f0ebe1] border border-[#e7e2d8] rounded-sm flex items-center justify-center text-[#8a1c27] text-sm font-headline italic p-4 text-center mb-4">
                <?= e($categoria['nome']) ?>
              </div>
            <?php endif; ?>

            <?php if (!empty($item['chapeu'])): ?>
              <span class="editorial-badge badge-crimson mb-1.5"><?= e($item['chapeu']) ?></span>
            <?php endif; ?>

            <h2 class="font-headline font-bold text-[#1e1a18] leading-snug mb-2">
              <a href="<?= BASE_URL ?>/noticia.php?slug=<?= urlencode($item['slug']) ?>">
                <?= e($item['titulo']) ?>
              </a>
            </h2>

            <?php if (!empty($item['subtitulo'])): ?>
              <p class="text-sm text-[#4b443f] font-sans leading-relaxed line-clamp-3 mb-3">
                <?= e($item['subtitulo']) ?>
              </p>
            <?php endif; ?>
          </div>

          <p class="meta">
            <time datetime="<?= date('Y-m-d', strtotime($item['publicado_em'])) ?>"><?= e((string)(format_date_ptbr($item['publicado_em'], 'd M Y') ?? date('d/m/Y', strtotime($item['publicado_em'])))) ?></time>
            <a href="<?= BASE_URL ?>/noticia.php?slug=<?= urlencode($item['slug']) ?>" class="font-semibold text-[#8a1c27] hover:underline">Ler mais &rarr;</a>
          </p>
        </article>
      <?php endforeach; ?>
    </div>

    <!-- PAGINAÇÃO MODERNA -->
    <?php if ($total_paginas > 1): ?>
      <div class="mt-10 flex justify-center items-center space-x-2">
        <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
          <a href="<?= BASE_URL ?>/categoria.php?slug=<?= urlencode($slug) ?>&p=<?= $i ?>" 
             class="w-9 h-9 flex items-center justify-center text-xs font-bold rounded <?= $i === $pagina ? 'bg-[#0f4c5c] text-white shadow-sm' : 'bg-white text-gray-700 hover:bg-gray-100 border border-gray-300' ?>">
            <?= $i ?>
          </a>
        <?php endfor; ?>
      </div>
    <?php endif; ?>

  <?php else: ?>
    <div class="editorial-card p-12 text-center bg-white">
      <p class="text-gray-500 font-headline italic text-base">Ainda não há reportagens publicadas nesta categoria.</p>
      <a href="<?= BASE_URL ?>/index.php" class="btn-editorial-primary mt-4 inline-flex">
        Voltar para a Capa
      </a>
    </div>
  <?php endif; ?>

</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
