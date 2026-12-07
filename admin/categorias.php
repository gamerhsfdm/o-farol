<?php
/**
 * O FAROL - Gestão de Categorias (editorias)
 * Diretório master-detail: clique em uma categoria para ver suas notícias, editar ou criar novas.
 */
declare(strict_types=1);
$admin_title = "Categorias";
$admin_breadcrumb = "Categorias";
require_once __DIR__ . '/header.php';

$pdo = getDBConnection();
$mensagem = '';
$erro = '';
farol_flash_ler($mensagem, $erro);
$erro_carga = '';
$selected_cat_id = (int)($_GET['cat_id'] ?? $_POST['cat_id'] ?? 0);

// Criar nova categoria via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['criar_categoria'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = "Sessão inválida ou expirada. Tente novamente.";
    } else {
        $nome = trim($_POST['nome'] ?? '');
        $descricao = trim($_POST['descricao'] ?? '');
        $cor = trim($_POST['cor'] ?? '#a11d2b');
        $slug = slugify($nome);

        if (empty($nome)) {
            $erro = "O nome da categoria é obrigatório.";
        } elseif ($pdo) {
            try {
                $stmt = $pdo->prepare("INSERT INTO categorias (nome, slug, descricao, cor, ativo, no_menu, ordem) VALUES (?, ?, ?, ?, 1, 1, 99)");
                $stmt->execute([$nome, $slug, $descricao, $cor]);
                $novoId = (int)$pdo->lastInsertId();
                $selected_cat_id = $novoId;
                log_audit('criar_categoria', 'categorias', $novoId, "Categoria '{$nome}' criada");
                $mensagem = "Categoria '{$nome}' cadastrada com sucesso!";
            } catch (Exception $e) {
                $erro = farol_erro_seguro($e, "Erro ao salvar categoria.");
            }
        } else {
            $erro = "Banco de dados inacessível no momento.";
        }
    }
}

// Editar categoria existente via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['editar_categoria'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = "Sessão inválida ou expirada. Tente novamente.";
    } else {
        $edit_id = (int)($_POST['cat_id'] ?? 0);
        $nome = trim($_POST['nome'] ?? '');
        $descricao = trim($_POST['descricao'] ?? '');
        $cor = ui_color($_POST['cor'] ?? null, '#a11d2b');
        $slug_input = trim($_POST['slug'] ?? '');
        $slug = $slug_input !== '' ? slugify($slug_input) : slugify($nome);
        $no_menu = isset($_POST['no_menu']) ? 1 : 0;
        $ordem = max(0, (int)($_POST['ordem'] ?? 0));

        if ($edit_id <= 0 || $nome === '') {
            $erro = "Informe um nome válido para atualizar a categoria.";
        } elseif ($pdo) {
            try {
                $stmt = $pdo->prepare("UPDATE categorias SET nome = ?, slug = ?, descricao = ?, cor = ?, no_menu = ?, ordem = ? WHERE id = ?");
                $stmt->execute([$nome, $slug, $descricao, $cor, $no_menu, $ordem, $edit_id]);
                $selected_cat_id = $edit_id;
                log_audit('editar_categoria', 'categorias', $edit_id, "Categoria '{$nome}' atualizada");
                $mensagem = "Categoria '{$nome}' atualizada com sucesso!";
            } catch (Exception $e) {
                $erro = farol_erro_seguro($e, "Erro ao atualizar categoria.");
            }
        }
    }
}

// Alternar status da categoria (Ativar/Ocultar)
$ap = farol_acao_post();
if ($ap && $ap['acao'] === 'alternar' && $pdo) {
    if (!$ap['csrf_ok']) {
        $erro = "Sessão inválida ou expirada. Tente novamente.";
    } else {
        try {
            $idToggle = $ap['id'];
            $stmt = $pdo->prepare("UPDATE categorias SET ativo = NOT ativo WHERE id = ?");
            $stmt->execute([$idToggle]);
            if ($selected_cat_id <= 0) {
                $selected_cat_id = $idToggle;
            }
            log_audit('toggle_categoria', 'categorias', $idToggle, "Status da categoria #{$idToggle} alternado");
            farol_flash('ok', "Status da categoria atualizado com sucesso!");
            farol_redirecionar_mesma_pagina();
        } catch (Exception $e) {
            $erro = "Não foi possível atualizar o status da categoria.";
        }
    }
}

// Categorias do banco com contagem real de notícias
$categorias_cards = [];
if ($pdo) {
    try {
        $stmt = $pdo->query("SELECT c.*, COUNT(n.id) as qtd_noticias
                             FROM categorias c
                             LEFT JOIN noticias n ON c.id = n.categoria_id
                             GROUP BY c.id
                             ORDER BY c.ordem ASC, c.nome ASC");
        $bdCats = $stmt->fetchAll();
        foreach ($bdCats as $c) {
            $categorias_cards[] = [
                'id' => (int)$c['id'],
                'nome' => $c['nome'],
                'slug' => $c['slug'] ?? '',
                'desc_raw' => $c['descricao'] ?? '',
                'desc' => ($c['descricao'] ?: 'Editoria do jornal O Farol.'),
                'qtd' => (int)($c['qtd_noticias'] ?? 0),
                'cor' => ui_color($c['cor'] ?? null, '#a11d2b'),
                'ativo' => !empty($c['ativo']),
                'no_menu' => !empty($c['no_menu']),
                'ordem' => (int)($c['ordem'] ?? 0)
            ];
        }
    } catch (Exception $e) {
        $erro_carga = farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }
}

// Categoria selecionada (padrão: primeira da lista)
$cat_atual = null;
foreach ($categorias_cards as $c_item) {
    if ($c_item['id'] === $selected_cat_id) {
        $cat_atual = $c_item;
        break;
    }
}
if (!$cat_atual && !empty($categorias_cards)) {
    $cat_atual = $categorias_cards[0];
}

// Notícias da categoria selecionada
$noticias_cat = [];
if ($pdo && $cat_atual) {
    try {
        $stmtN = $pdo->prepare("SELECT n.id, n.titulo, n.slug, n.status, n.imagem_capa, n.visualizacoes, n.publicado_em, n.criado_em,
                                COALESCE((SELECT GROUP_CONCAT(a.nome SEPARATOR ', ') FROM autores a JOIN noticia_autores na ON a.id = na.autor_id WHERE na.noticia_id = n.id), 'Redação') AS autores_nomes
                                FROM noticias n
                                WHERE n.categoria_id = ?
                                ORDER BY COALESCE(n.publicado_em, n.criado_em) DESC, n.id DESC
                                LIMIT 25");
        $stmtN->execute([$cat_atual['id']]);
        $noticias_cat = $stmtN->fetchAll();
    } catch (Exception $e) {
        $erro_carga = $erro_carga ?: farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }
}
?>

<?= ui_page_header('Categorias', 'Clique em uma editoria para visualizar suas notícias, editar informações ou criar novas publicações.',
    '<button type="button" class="btn btn--primary" data-modal-open="modal-nova-categoria">' . ui_icon('plus') . ' Nova categoria</button>') ?>

<?= ui_alerts($mensagem, $erro) ?>
<?php if ($erro_carga !== ''): ?><?= ui_load_error($erro_carga) ?><?php endif; ?>

<?php if (empty($categorias_cards)): ?>
  <div class="card">
    <?= ui_empty('folder', 'Nenhuma categoria cadastrada', 'Crie a primeira editoria para organizar as reportagens do jornal.',
        '<button type="button" class="btn btn--primary" data-modal-open="modal-nova-categoria">' . ui_icon('plus') . ' Nova categoria</button>') ?>
  </div>
<?php else: ?>
  <?php
    $max_cat_qtd = 1;
    foreach ($categorias_cards as $c_tmp) {
      if ($c_tmp['qtd'] > $max_cat_qtd) $max_cat_qtd = $c_tmp['qtd'];
    }
  ?>
  <div class="split categories-workspace">
    <!-- Lista de categorias -->
    <div class="cat-index categories-workspace__index" aria-label="Lista de categorias">
      <?php foreach ($categorias_cards as $cat):
        $vol_pct = $cat['qtd'] > 0 ? max(6, (int)round(($cat['qtd'] / $max_cat_qtd) * 100)) : 0;
        $is_sel = ($cat_atual && $cat['id'] === $cat_atual['id']);
      ?>
        <a href="?cat_id=<?= (int)$cat['id'] ?>" class="cat-index__row <?= $is_sel ? 'is-selected' : '' ?>" style="<?= $is_sel ? 'border-left-color:' . e($cat['cor']) : '' ?>">
          <div class="cat-index__id">
            <span class="cat-index__swatch" style="background: <?= e($cat['cor']) ?>"></span>
            <div style="min-width:0">
              <div class="cat-index__name"><?= e($cat['nome']) ?></div>
              <div class="cat-index__desc"><?= e($cat['desc']) ?></div>
            </div>
          </div>
          <div class="cat-index__vol">
            <span class="cat-index__vol-txt"><?= $cat['qtd'] ?> notícia<?= $cat['qtd'] === 1 ? '' : 's' ?></span>
            <span class="cat-index__vol-bar"><i style="width: <?= $vol_pct ?>%; background: <?= e($cat['cor']) ?>"></i></span>
          </div>
          <div class="cat-index__status">
            <?= $cat['ativo'] ? ui_badge('Ativa', 'ok') : ui_badge('Oculta') ?>
          </div>
        </a>
      <?php endforeach; ?>
    </div>

    <!-- Painel da categoria selecionada -->
    <?php if ($cat_atual): ?>
      <div class="card card--flush sticky-panel categories-workspace__detail" id="categoria-detalhe">
        <div class="card__head cat-detail__head">
          <div class="cat-detail__info">
            <div class="row cat-detail__meta">
              <span class="cat-index__swatch" style="background: <?= e($cat_atual['cor']) ?>;margin-top:0"></span>
              <span class="mono muted text-xs cat-detail__slug">/categoria/<?= e($cat_atual['slug']) ?></span>
              <?= $cat_atual['ativo'] ? ui_badge('Ativa', 'ok') : ui_badge('Oculta') ?>
            </div>
            <h2 style="font-size:19px;font-weight:700;letter-spacing:-0.02em"><?= e($cat_atual['nome']) ?></h2>
            <p class="muted text-sm" style="margin-top:4px"><?= e($cat_atual['desc']) ?></p>
          </div>
          <div class="cat-detail__actions">
            <button type="button" class="btn btn--sm" data-modal-open="modal-editar-categoria">
              <?= ui_icon('sliders', 'ic--sm') ?> Editar categoria
            </button>
            <?= ui_acao_post('alternar', (int)$cat_atual['id'], $cat_atual['ativo'] ? 'Ocultar' : 'Ativar', 'btn btn--sm btn--ghost') ?>
            <a href="<?= BASE_URL ?>/categoria.php?slug=<?= urlencode($cat_atual['slug']) ?>" target="_blank" rel="noopener" class="icon-btn icon-btn--sm icon-btn--line" title="Ver editoria no portal" aria-label="Ver no portal">
              <?= ui_icon('external', 'ic--sm') ?>
            </a>
            <a href="<?= BASE_URL ?>/admin/editor.php?cat_id=<?= (int)$cat_atual['id'] ?>" class="btn btn--sm btn--primary">
              <?= ui_icon('plus', 'ic--sm') ?> Nova notícia
            </a>
          </div>
        </div>

        <?php if (empty($noticias_cat)): ?>
          <?= ui_empty('news', 'Nenhuma notícia nesta categoria', 'Ainda não há reportagens vinculadas a ' . $cat_atual['nome'] . '.',
              '<a href="' . BASE_URL . '/admin/editor.php?cat_id=' . (int)$cat_atual['id'] . '" class="btn btn--primary">' . ui_icon('pen') . ' Escrever primeira notícia</a>') ?>
        <?php else: ?>
          <div class="list categories-workspace__news-list">
            <?php foreach ($noticias_cat as $n): ?>
              <div class="list__item">
                <?php if (!empty($n['imagem_capa'])): ?>
                  <img src="<?= BASE_URL ?>/<?= e((string)$n['imagem_capa']) ?>" alt="" class="thumb" loading="lazy">
                <?php else: ?>
                  <div class="thumb"><?= ui_icon('image', 'ic--sm') ?></div>
                <?php endif; ?>
                <div class="grow">
                  <a href="<?= BASE_URL ?>/admin/editor.php?id=<?= (int)$n['id'] ?>" class="cell__title clamp-2"><?= e($n['titulo']) ?></a>
                  <div class="cell__meta">
                    <?= e($n['autores_nomes']) ?> · <?= e(ui_date($n['publicado_em'] ?? $n['criado_em'] ?? null)) ?> · <?= number_format((int)$n['visualizacoes'], 0, ',', '.') ?> leituras
                  </div>
                </div>
                <?= ui_news_status($n['status'] ?? '') ?>
                <span class="row-actions">
                  <a href="<?= BASE_URL ?>/admin/editor.php?id=<?= (int)$n['id'] ?>" class="icon-btn icon-btn--sm" title="Editar notícia" aria-label="Editar"><?= ui_icon('pen') ?></a>
                  <a href="<?= BASE_URL ?>/admin/preview.php?id=<?= (int)$n['id'] ?>" target="_blank" rel="noopener" class="icon-btn icon-btn--sm" title="Pré-visualizar" aria-label="Preview"><?= ui_icon('eye') ?></a>
                  <?php if (($n['status'] ?? '') === 'publicado'): ?>
                    <a href="<?= BASE_URL ?>/noticia.php?slug=<?= urlencode((string)$n['slug']) ?>" target="_blank" rel="noopener" class="icon-btn icon-btn--sm" title="Ver no portal" aria-label="Ver no site"><?= ui_icon('external') ?></a>
                  <?php endif; ?>
                </span>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="card__foot">
            <span><?= count($noticias_cat) ?> de <?= $cat_atual['qtd'] ?> notícia<?= $cat_atual['qtd'] === 1 ? '' : 's' ?></span>
            <a href="<?= BASE_URL ?>/admin/noticias.php?categoria=<?= (int)$cat_atual['id'] ?>" class="link">Gerenciar todas em Notícias &rarr;</a>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<!-- Modal: nova categoria -->
<div id="modal-nova-categoria" class="modal" role="dialog" aria-modal="true" aria-labelledby="titulo-nova-categoria">
  <form method="POST" action="" class="modal__panel">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <div class="modal__head">
      <h3 class="modal__title" id="titulo-nova-categoria">Nova categoria editorial</h3>
      <button type="button" class="icon-btn icon-btn--sm" data-modal-close aria-label="Fechar"><?= ui_icon('x') ?></button>
    </div>
    <div class="modal__body">
      <div class="field">
        <label class="label" for="cat-nome">Nome da categoria *</label>
        <input type="text" id="cat-nome" name="nome" required placeholder="Ex: Robótica e Automação" class="input">
      </div>
      <div class="field">
        <label class="label" for="cat-desc">Descrição</label>
        <textarea id="cat-desc" name="descricao" rows="2" placeholder="Breve resumo dos temas abordados..." class="textarea"></textarea>
      </div>
      <div class="field">
        <label class="label" for="cat-cor">Cor temática</label>
        <div class="row">
          <input type="color" id="cat-cor" name="cor" value="#a11d2b" class="color-input">
          <span class="hint">Usada na identificação visual da editoria.</span>
        </div>
      </div>
    </div>
    <div class="modal__foot">
      <button type="button" class="btn" data-modal-close>Cancelar</button>
      <button type="submit" name="criar_categoria" value="1" class="btn btn--primary">Cadastrar categoria</button>
    </div>
  </form>
</div>

<!-- Modal: editar categoria selecionada -->
<?php if ($cat_atual): ?>
<div id="modal-editar-categoria" class="modal" role="dialog" aria-modal="true" aria-labelledby="titulo-editar-categoria">
  <form method="POST" action="?cat_id=<?= (int)$cat_atual['id'] ?>" class="modal__panel">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="cat_id" value="<?= (int)$cat_atual['id'] ?>">
    <div class="modal__head">
      <h3 class="modal__title" id="titulo-editar-categoria">Editar categoria</h3>
      <button type="button" class="icon-btn icon-btn--sm" data-modal-close aria-label="Fechar"><?= ui_icon('x') ?></button>
    </div>
    <div class="modal__body">
      <div class="field">
        <label class="label" for="edit-cat-nome">Nome da categoria *</label>
        <input type="text" id="edit-cat-nome" name="nome" required value="<?= e($cat_atual['nome']) ?>" class="input">
      </div>
      <div class="form-grid">
        <div class="field">
          <label class="label" for="edit-cat-slug">Slug da URL</label>
          <input type="text" id="edit-cat-slug" name="slug" value="<?= e($cat_atual['slug']) ?>" class="input mono">
        </div>
        <div class="field">
          <label class="label" for="edit-cat-ordem">Ordem no menu</label>
          <input type="number" id="edit-cat-ordem" name="ordem" min="0" value="<?= (int)$cat_atual['ordem'] ?>" class="input">
        </div>
      </div>
      <div class="field">
        <label class="label" for="edit-cat-desc">Descrição</label>
        <textarea id="edit-cat-desc" name="descricao" rows="2" class="textarea"><?= e($cat_atual['desc_raw']) ?></textarea>
      </div>
      <div class="form-grid">
        <div class="field">
          <label class="label" for="edit-cat-cor">Cor temática</label>
          <div class="row">
            <input type="color" id="edit-cat-cor" name="cor" value="<?= e($cat_atual['cor']) ?>" class="color-input">
            <span class="hint"><?= e($cat_atual['cor']) ?></span>
          </div>
        </div>
        <div class="field" style="align-content:end">
          <label class="check">
            <input type="checkbox" name="no_menu" value="1" <?= $cat_atual['no_menu'] ? 'checked' : '' ?>>
            <span>Exibir no menu do portal</span>
          </label>
        </div>
      </div>
    </div>
    <div class="modal__foot">
      <button type="button" class="btn" data-modal-close>Cancelar</button>
      <button type="submit" name="editar_categoria" value="1" class="btn btn--primary">Salvar alterações</button>
    </div>
  </form>
</div>
<?php endif; ?>

<script>
(function () {
  /* Em telas de coluna única, ao escolher uma categoria leva direto aos detalhes. */
  var d = document.getElementById('categoria-detalhe');
  if (!d || !/[?&]cat_id=/.test(location.search)) { return; }
  if (window.matchMedia('(max-width: 900px)').matches) {
    var reduz = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    requestAnimationFrame(function () { d.scrollIntoView({ block: 'start', behavior: reduz ? 'auto' : 'smooth' }); });
  }
})();
</script>

<?= ui_form_acao_post() ?>
<?php require_once __DIR__ . '/footer.php'; ?>
