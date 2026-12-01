<?php
/**
 * O FAROL - Busca Funcional e Moderna no Acervo
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

$termo = trim($_GET['q'] ?? '');
$pdo = getDBConnection();
$resultados = [];

if ($pdo && !empty($termo)) {
    try {
        $busca = '%' . $termo . '%';
        $stmt = $pdo->prepare("SELECT n.*, c.nome as categoria_nome 
                               FROM noticias n 
                               JOIN categorias c ON n.categoria_id = c.id 
                               WHERE n.status = 'publicado' 
                                 AND (n.titulo LIKE ? OR n.subtitulo LIKE ? OR n.conteudo LIKE ? OR n.meta_keywords LIKE ?) 
                               ORDER BY n.publicado_em DESC LIMIT 25");
        $stmt->execute([$busca, $busca, $busca, $busca]);
        $resultados = $stmt->fetchAll();
        farol_registrar_busca($pdo, $termo, count($resultados));
    } catch (Exception $e) {
        error_log('O Farol: falha na busca pública: ' . $e->getMessage());
    }
}

$page_title = !empty($termo) ? 'Busca: ' . $termo : 'Pesquisa no Acervo';
require_once __DIR__ . '/includes/header.php';
?>

<main id="conteudo-principal" class="container-farol py-8 site-listing site-search">
  <header class="listing-masthead mb-8">
    <div class="flex items-center gap-2 mb-2">
      <span class="editorial-badge badge-teal">Acervo digital</span>
    </div>
    <h1 class="font-bold text-[#0f172a] mb-5">
      Pesquisar no acervo
    </h1>
    
    <form action="<?= BASE_URL ?>/busca.php" method="GET" class="flex flex-col sm:flex-row gap-3 max-w-2xl">
      <div class="relative flex-1">
        <input type="text" name="q" value="<?= e($termo) ?>" placeholder="Digite termos, assuntos, projetos, autores..." 
               class="w-full border border-[#cbd5e1] rounded-lg px-4 py-2.5 text-sm bg-white transition-all">
      </div>
      <button type="submit" class="btn-editorial-primary py-2.5 px-6 rounded-lg">
        Pesquisar
      </button>
    </form>
    
    <?php if (!empty($termo)): ?>
      <p class="text-xs text-[#64748b] mt-4">
        Resultados para "<strong><?= e($termo) ?></strong>" &middot; <strong><?= count($resultados) ?></strong> <?= count($resultados) === 1 ? 'reportagem encontrada' : 'reportagens encontradas' ?>
      </p>
    <?php endif; ?>
  </header>

  <?php if (!empty($termo)): ?>
    <?php if (!empty($resultados)): ?>
      <div class="max-w-3xl">
        <?php foreach ($resultados as $item): ?>
          <article class="news-card news-card--horizontal">
            <span class="editorial-badge badge-crimson"><?= strtoupper(e($item['categoria_nome'])) ?></span>
            <h2 class="font-headline font-bold text-[#1e1a18] leading-snug my-2">
              <a href="<?= BASE_URL ?>/noticia.php?slug=<?= urlencode($item['slug']) ?>">
                <?= e($item['titulo']) ?>
              </a>
            </h2>
            <p class="text-sm text-[#4b443f] font-sans leading-relaxed mb-3">
              <?= e($item['subtitulo']) ?>
            </p>
            <div class="meta">
              <time datetime="<?= date('Y-m-d', strtotime($item['publicado_em'])) ?>"><?= e((string)(format_date_ptbr($item['publicado_em'], 'j \d\e F \d\e Y') ?? date('d/m/Y', strtotime($item['publicado_em'])))) ?></time>
              <a href="<?= BASE_URL ?>/noticia.php?slug=<?= urlencode($item['slug']) ?>" class="text-[#8a1c27] font-semibold hover:underline">
                Ler matéria completa &rarr;
              </a>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="py-12 text-center border-b border-[#e7e2d8]">
        <p class="text-[#4b443f] font-headline italic text-lg">Nenhuma matéria foi encontrada com os termos informados.</p>
        <p class="text-xs text-[#6c645d] mt-2">Experimente buscar por palavras-chave mais genéricas (ex: robótica, futsal, leitura, feira).</p>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
