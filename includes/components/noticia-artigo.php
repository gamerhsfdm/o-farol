<?php
/**
 * O FAROL — Componente de Artigo Editorial Reutilizável
 * Utilizado por noticia.php e pelo preview dinâmico em admin/preview.php
 * Espera $noticia (array) e $autores (array).
 */
declare(strict_types=1);

if (!isset($noticia)) {
    return;
}

$autores = $autores ?? [];
$foto_exibida = (string)($noticia['imagem_capa'] ?? '');
$is_preview = !empty($is_preview);

$nomes_autores = !empty($autores)
    ? implode(' e ', array_filter(array_map(fn($a) => is_array($a) ? ($a['nome'] ?? '') : (string)$a, $autores)))
    : 'Equipe O Farol';
$iniciais_autor = mb_strtoupper(mb_substr($nomes_autores, 0, 2, 'UTF-8'), 'UTF-8');
$data_pub = !empty($noticia['publicado_em']) ? (string)$noticia['publicado_em'] : date('Y-m-d H:i:s');
$data_formatada = format_date_ptbr($data_pub, 'j \d\e F \d\e Y \à\s H:i') ?? date('d/m/Y \à\s H:i', strtotime($data_pub));
?>

<article class="article-reading">

  <?php if ($is_preview): ?>
    <div style="background:#fef2f2;border:1px dashed #dc2626;color:#991b1b;padding:10px 14px;border-radius:8px;font-size:12px;font-weight:700;letter-spacing:0.04em;text-transform:uppercase;margin-bottom:1.5rem;display:flex;align-items:center;justify-content:space-between">
      <span>Pré-visualização editorial — Não publicado</span>
      <span style="font-weight:500;text-transform:none">Atualização em tempo real</span>
    </div>
  <?php endif; ?>

  <!-- Cabeçalho Editorial da Notícia -->
  <header class="art-header">
    <div class="art-tags">
      <?php if (!empty($noticia['categoria_slug'])): ?>
        <a href="<?= BASE_URL ?>/categoria.php?slug=<?= urlencode((string)$noticia['categoria_slug']) ?>" class="editorial-badge badge-crimson">
          <?= e($noticia['categoria_nome'] ?? 'Geral') ?>
        </a>
      <?php else: ?>
        <span class="editorial-badge badge-crimson"><?= e($noticia['categoria_nome'] ?? 'Geral') ?></span>
      <?php endif; ?>

      <?php if (!empty($noticia['chapeu'])): ?>
        <span class="editorial-badge badge-teal"><?= e($noticia['chapeu']) ?></span>
      <?php endif; ?>
    </div>

    <h1><?= e($noticia['titulo'] ?? 'Título da reportagem') ?></h1>

    <?php if (!empty($noticia['subtitulo'])): ?>
      <p class="art-lead"><?= e($noticia['subtitulo']) ?></p>
    <?php endif; ?>

    <!-- Assinatura Editorial e Metadados -->
    <div class="art-byline">
      <div class="art-byline__author">
        <span class="art-byline__avatar" aria-hidden="true"><?= e($iniciais_autor) ?></span>
        <div>
          <div class="art-byline__names">Por <?= e($nomes_autores) ?></div>
          <div class="art-byline__date">
            <time datetime="<?= date('Y-m-d\TH:i', strtotime($data_pub)) ?>"><?= e($data_formatada) ?></time>
          </div>
        </div>
      </div>

      <div class="art-byline__stats">
        <span><?= (int)($noticia['tempo_leitura'] ?? 3) ?> min de leitura</span>
        <span><?= (int)($noticia['visualizacoes'] ?? 0) ?> <?= (int)($noticia['visualizacoes'] ?? 0) === 1 ? 'leitura' : 'leituras' ?></span>
      </div>
    </div>
  </header>

  <!-- Imagem de Capa em Alta Resolução -->
  <?php if ($foto_exibida !== ''): ?>
    <figure class="art-figure">
      <div class="art-figure__imgwrap">
        <img src="<?= (str_starts_with($foto_exibida, 'http://') || str_starts_with($foto_exibida, 'https://')) ? e($foto_exibida) : BASE_URL . '/' . e(ltrim($foto_exibida, '/')) ?>" 
             alt="<?= e($noticia['titulo'] ?? '') ?>" 
             data-caption="<?= e($noticia['legenda_capa'] ?? '') ?>"
             class="zoomable-image"<?= capa_foco_style($noticia['capa_foco'] ?? null) ?>>
      </div>
      <?php if (!empty($noticia['legenda_capa']) || !empty($noticia['credito_foto'])): ?>
        <figcaption>
          <span><?= e($noticia['legenda_capa'] ?? '') ?></span>
          <?php if (!empty($noticia['credito_foto'])): ?>
            <span class="credit"><?= e($noticia['credito_foto']) ?></span>
          <?php endif; ?>
        </figcaption>
      <?php endif; ?>
    </figure>
  <?php endif; ?>

  <!-- Correções e atualizações públicas -->
  <?php if (!empty($noticia['correcoes_publicas'])): ?>
    <aside class="art-corrections" aria-label="Correções e atualizações desta matéria" style="margin:0 0 24px;display:grid;gap:10px">
      <?php foreach ($noticia['correcoes_publicas'] as $corr):
        $eh_correcao = ($corr['tipo'] ?? '') === 'correcao';
      ?>
        <div role="note" style="border-left:4px solid <?= $eh_correcao ? '#b91c1c' : '#0369a1' ?>;background:<?= $eh_correcao ? '#fef2f2' : '#f0f9ff' ?>;padding:12px 16px;border-radius:0 8px 8px 0;font-size:.95rem;line-height:1.5">
          <strong style="text-transform:uppercase;letter-spacing:.05em;font-size:.75rem;color:<?= $eh_correcao ? '#991b1b' : '#075985' ?>"><?= $eh_correcao ? 'Correção' : 'Atualização' ?> · <?= e(date('d/m/Y \à\s H:i', strtotime((string)$corr['criado_em']))) ?></strong>
          <div style="margin-top:4px;color:#1f2937"><?= e((string)$corr['texto']) ?></div>
        </div>
      <?php endforeach; ?>
    </aside>
  <?php endif; ?>

  <!-- Pull Quote Editorial em Destaque -->
  <?php if (!empty($noticia['citacao_destaque'])): ?>
    <div class="farol-quote-box">
      <p>“<?= e($noticia['citacao_destaque']) ?>”</p>
      <?php if (!empty($noticia['citacao_autor'])): ?>
        <span>— <?= e($noticia['citacao_autor']) ?></span>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <!-- Corpo da Matéria (Sanitizado) -->
  <div class="article-prose">
    <?= sanitize_html_content($noticia['conteudo'] ?? '') ?>
  </div>

  <!-- Orientação Pedagógica -->
  <?php if (!empty($noticia['professor_orientador'])): ?>
    <div class="art-advisor">
      <div>
        <div class="art-advisor__kicker">Orientação Pedagógica</div>
        <div class="art-advisor__name"><?= e($noticia['professor_orientador']) ?></div>
      </div>
      <span class="art-advisor__inst">Sesc &middot; Senac</span>
    </div>
  <?php endif; ?>

  <!-- Ficha da Equipe Discente -->
  <?php if (!empty($autores)): ?>
    <div class="art-authors">
      <h4 class="art-authors__title">Equipe responsável pela cobertura</h4>
      <div class="art-authors__grid">
        <?php foreach ($autores as $autor):
          $nomeAut  = is_array($autor) ? ($autor['nome'] ?? '') : (string)$autor;
          $cargoAut = is_array($autor) ? ($autor['cargo'] ?? 'Repórter Discente') : 'Repórter Discente';
          $turmaAut = is_array($autor) ? ($autor['turma'] ?? '') : '';
          $iniAut   = mb_strtoupper(mb_substr($nomeAut, 0, 1, 'UTF-8'), 'UTF-8');
        ?>
          <div class="art-author-card">
            <span class="art-author-card__avatar" aria-hidden="true"><?= e($iniAut) ?></span>
            <div>
              <div class="art-author-card__name"><?= e($nomeAut) ?></div>
              <div class="art-author-card__role"><?= e($cargoAut) ?></div>
              <?php if (!empty($turmaAut)): ?>
                <div class="art-author-card__class"><?= e($turmaAut) ?></div>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
