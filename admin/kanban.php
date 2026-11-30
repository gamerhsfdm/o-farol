<?php
/**
 * O FAROL - Quadro editorial (Kanban)
 * Matérias por etapa do fluxo; arraste o cartão (ou use o seletor) para mudar o status.
 * Permissões e checklist de publicação são aplicados no servidor (api-kanban.php).
 */
declare(strict_types=1);
$admin_title = "Quadro editorial";
$admin_breadcrumb = "Quadro editorial";
require_once __DIR__ . '/header.php';

$pdo = getDBConnection();
$erro_carga = '';

$autor_filter = (int)($_GET['autor'] ?? 0);
$categoria_filter = (int)($_GET['categoria'] ?? 0);
$minhas = isset($_GET['minhas']) && $_GET['minhas'] === '1';
$ver_arquivadas = isset($_GET['arquivadas']) && $_GET['arquivadas'] === '1';

$colunas = [
    'rascunho'  => ['Rascunho', 'pen'],
    'revisao'   => ['Em revisão', 'eye'],
    'aprovado'  => ['Aprovada', 'check-c'],
    'agendado'  => ['Agendada', 'calendar'],
    'publicado' => ['Publicada (30 dias)', 'globe'],
];
if ($ver_arquivadas) {
    $colunas['arquivado'] = ['Arquivada', 'folder'];
}

$cartoes = array_fill_keys(array_keys($colunas), []);
$cats = [];
$autores = [];

if ($pdo) {
    try {
        $cats = $pdo->query("SELECT id, nome FROM categorias ORDER BY nome ASC")->fetchAll();
        $autores = $pdo->query("SELECT id, nome FROM autores WHERE ativo = 1 ORDER BY nome ASC")->fetchAll();
    } catch (Exception $e) {
        $erro_carga = farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }

    $where = "(n.status IN ('rascunho','revisao','aprovado','agendado') OR (n.status = 'publicado' AND n.publicado_em >= DATE_SUB(NOW(), INTERVAL 30 DAY))"
        . ($ver_arquivadas ? " OR (n.status = 'arquivado' AND n.atualizado_em >= DATE_SUB(NOW(), INTERVAL 30 DAY))" : "") . ")";
    $params = [];
    if (!can('noticias.ver_todas') || $minhas) {
        $where .= " AND n.criado_por = ?";
        $params[] = user_id();
    }
    if ($categoria_filter > 0) {
        $where .= " AND n.categoria_id = ?";
        $params[] = $categoria_filter;
    }
    if ($autor_filter > 0) {
        $where .= " AND EXISTS (SELECT 1 FROM noticia_autores nax WHERE nax.noticia_id = n.id AND nax.autor_id = ?)";
        $params[] = $autor_filter;
    }

    $sql = "SELECT n.id, n.titulo, n.subtitulo, n.conteudo, n.status, n.categoria_id, n.imagem_capa, n.legenda_capa, n.credito_foto,
                   n.meta_description, n.meta_keywords, n.professor_orientador, n.criado_por, n.atualizado_em, n.agendado_para, n.publicado_em,
                   c.nome AS cat_nome,
                   (SELECT GROUP_CONCAT(a.nome SEPARATOR ', ') FROM autores a JOIN noticia_autores na ON a.id = na.autor_id WHERE na.noticia_id = n.id) AS autores_nomes,
                   (SELECT COUNT(*) FROM noticia_autores na2 WHERE na2.noticia_id = n.id) AS autores_qtd,
                   %NOTAS% AS notas_abertas
            FROM noticias n JOIN categorias c ON c.id = n.categoria_id
            WHERE $where ORDER BY n.atualizado_em DESC, n.id DESC LIMIT 300";
    try {
        try {
            $st = $pdo->prepare(str_replace('%NOTAS%', "(SELECT COUNT(*) FROM noticia_notas nn WHERE nn.noticia_id = n.id AND nn.status_resolvido = 0)", $sql));
            $st->execute($params);
        } catch (Exception $e) {
            // tabela de notas ainda inexistente
            $st = $pdo->prepare(str_replace('%NOTAS%', "0", $sql));
            $st->execute($params);
        }
        foreach ($st->fetchAll() as $n) {
            if (isset($cartoes[$n['status']])) {
                $cartoes[$n['status']][] = $n;
            }
        }
    } catch (Exception $e) {
        $erro_carga = $erro_carga ?: farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }
}

$total_cartoes = array_sum(array_map('count', $cartoes));
$qs = static function (array $extra) {
    $base = array_filter([
        'autor' => $_GET['autor'] ?? '', 'categoria' => $_GET['categoria'] ?? '',
        'minhas' => $_GET['minhas'] ?? '', 'arquivadas' => $_GET['arquivadas'] ?? '',
    ], static fn($v) => $v !== '' && $v !== '0');
    return '?' . http_build_query(array_filter(array_merge($base, $extra), static fn($v) => $v !== '' && $v !== null));
};
?>
<style>
  .kb-board { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(260px, 1fr); gap: 14px; overflow-x: auto; padding-bottom: 12px; align-items: start; }
  .kb-col { background: #f6f5f1; border: 1px solid var(--line); border-radius: var(--r-lg); display: flex; flex-direction: column; min-height: 220px; }
  .kb-col__head { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 12px 14px; font-size: 12.5px; font-weight: 700; letter-spacing: .02em; text-transform: uppercase; color: var(--ink-2); }
  .kb-col__head span { display: inline-flex; align-items: center; gap: 6px; }
  .kb-count { background: var(--surface); border: 1px solid var(--line); border-radius: 999px; padding: 1px 8px; font-size: 11.5px; color: var(--muted); }
  .kb-list { display: grid; gap: 10px; padding: 0 10px 12px; min-height: 60px; flex: 1; align-content: start; }
  .kb-col.is-over { outline: 2px dashed var(--brand); outline-offset: -4px; background: #eef4f6; }
  .kb-card { background: var(--surface); border: 1px solid var(--line); border-radius: 10px; padding: 12px; display: grid; gap: 8px; }
  .kb-card[draggable="true"] { cursor: grab; }
  .kb-card.is-dragging { opacity: .45; }
  .kb-card.is-busy { opacity: .6; pointer-events: none; }
  .kb-card__title { font-size: 13.5px; font-weight: 600; line-height: 1.3; color: var(--ink); text-decoration: none; }
  .kb-card__title:hover { text-decoration: underline; }
  .kb-meta { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; font-size: 11.5px; color: var(--muted); }
  .kb-foot { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
  .kb-move { height: 28px; font-size: 12px; padding: 0 26px 0 8px; max-width: 150px; }
  .kb-empty { font-size: 12.5px; color: var(--muted); text-align: center; padding: 18px 8px; }
  .kb-filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; margin-bottom: 16px; }
  .kb-filters .field { min-width: 170px; }
  .kb-live { position: sticky; top: 8px; z-index: 5; }
</style>

<?= ui_page_header('Quadro editorial', 'Acompanhe cada matéria pela etapa do fluxo. Arraste um cartão para mudar o status — o checklist de publicação é verificado automaticamente.',
    '<a href="' . BASE_URL . '/admin/editor.php" class="btn btn--primary">' . ui_icon('plus') . ' Nova reportagem</a>') ?>

<?php if ($erro_carga !== ''): ?><?= ui_load_error($erro_carga) ?><?php endif; ?>
<div class="kb-live" id="kb-live" aria-live="polite"></div>

<form method="GET" class="kb-filters">
  <div class="field">
    <label class="label" for="kb-cat">Categoria</label>
    <select id="kb-cat" name="categoria" class="select" onchange="this.form.submit()">
      <option value="0">Todas</option>
      <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $categoria_filter === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="field">
    <label class="label" for="kb-aut">Autor</label>
    <select id="kb-aut" name="autor" class="select" onchange="this.form.submit()">
      <option value="0">Todos</option>
      <?php foreach ($autores as $a): ?><option value="<?= (int)$a['id'] ?>" <?= $autor_filter === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['nome']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <?php if (can('noticias.ver_todas')): ?>
  <label style="display:flex;gap:6px;align-items:center;font-size:13px;height:36px">
    <input type="checkbox" name="minhas" value="1" <?= $minhas ? 'checked' : '' ?> onchange="this.form.submit()"> Só as minhas
  </label>
  <?php endif; ?>
  <label style="display:flex;gap:6px;align-items:center;font-size:13px;height:36px">
    <input type="checkbox" name="arquivadas" value="1" <?= $ver_arquivadas ? 'checked' : '' ?> onchange="this.form.submit()"> Mostrar arquivadas
  </label>
  <?php if ($autor_filter || $categoria_filter || $minhas): ?>
    <a class="btn btn--ghost btn--sm" href="<?= BASE_URL ?>/admin/kanban.php<?= $ver_arquivadas ? '?arquivadas=1' : '' ?>">Limpar filtros</a>
  <?php endif; ?>
</form>

<?php if ($pdo && $total_cartoes === 0 && $erro_carga === ''): ?>
  <?= ui_empty('columns', 'Nenhuma matéria no quadro', 'Crie uma reportagem ou ajuste os filtros para ver cartões aqui.', '<a href="' . BASE_URL . '/admin/editor.php" class="btn btn--primary">' . ui_icon('plus') . ' Nova reportagem</a>') ?>
<?php else: ?>
<div class="kb-board" id="kb-board">
  <?php foreach ($colunas as $chave => [$rotulo, $icone]): ?>
    <section class="kb-col" data-status="<?= e($chave) ?>" aria-label="<?= e($rotulo) ?>">
      <div class="kb-col__head"><span><?= ui_icon($icone, 'ic--sm') ?> <?= e($rotulo) ?></span><span class="kb-count" data-count><?= count($cartoes[$chave]) ?></span></div>
      <div class="kb-list">
        <?php foreach ($cartoes[$chave] as $n):
            $dados = $n; $dados['autores_qtd'] = (int)$n['autores_qtd']; $dados['notas_abertas'] = (int)$n['notas_abertas'];
            $resumo = farol_checklist_resumo(farol_checklist($dados));
            $editavel = can_edit_noticia($n);
            $destinos = [];
            foreach (FAROL_STATUS_NOTICIA as $st_dest) {
                if ($st_dest !== $n['status'] && can_set_status($st_dest)) { $destinos[] = $st_dest; }
            }
        ?>
          <article class="kb-card" data-id="<?= (int)$n['id'] ?>" data-status="<?= e($n['status']) ?>" <?= $editavel ? 'draggable="true"' : '' ?>>
            <a class="kb-card__title" href="<?= BASE_URL ?>/admin/editor.php?id=<?= (int)$n['id'] ?>"><?= e($n['titulo']) ?></a>
            <div class="kb-meta">
              <?= ui_badge($n['cat_nome'], 'brand') ?>
              <span><?= e($n['autores_nomes'] ?: 'Sem autor') ?></span>
            </div>
            <div class="kb-meta">
              <span data-check>
                <?= $resumo['bloqueios'] ? ui_badge('Checklist ' . $resumo['ok'] . '/' . $resumo['total'], 'bad') : ui_badge('Checklist ' . $resumo['ok'] . '/' . $resumo['total'], 'ok') ?>
              </span>
              <?php if ((int)$n['notas_abertas'] > 0): ?><?= ui_badge((int)$n['notas_abertas'] . ' nota(s)', 'warn') ?><?php endif; ?>
              <?php if ($n['status'] === 'agendado' && $n['agendado_para']): ?><span><?= ui_icon('clock', 'ic--sm') ?> <?= e(ui_date($n['agendado_para'])) ?></span><?php endif; ?>
            </div>
            <div class="kb-foot">
              <span class="kb-meta"><?= e(ui_ago($n['atualizado_em'])) ?></span>
              <?php if ($editavel && $destinos): ?>
                <select class="select kb-move" aria-label="Mover &quot;<?= e($n['titulo']) ?>&quot; para…" data-move>
                  <option value="">Mover para…</option>
                  <?php foreach ($destinos as $d): ?><option value="<?= e($d) ?>"><?= e(farol_rotulo_status($d)) ?></option><?php endforeach; ?>
                </select>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
        <?php if (empty($cartoes[$chave])): ?><div class="kb-empty" data-empty>Nenhuma matéria</div><?php endif; ?>
      </div>
    </section>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<script>
(function () {
  'use strict';
  var board = document.getElementById('kb-board');
  if (!board) { return; }
  var live = document.getElementById('kb-live');
  var csrf = <?= json_encode(csrf_token()) ?>;
  var apiUrl = <?= json_encode(BASE_URL . '/admin/api-kanban.php') ?>;
  var dragging = null;

  function esc(t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; }
  function aviso(tipo, texto) {
    live.innerHTML = '<div class="alert alert--' + tipo + '" role="alert"><div class="alert__text">' + esc(texto) + '</div></div>';
    clearTimeout(aviso._t);
    aviso._t = setTimeout(function () { live.innerHTML = ''; }, 7000);
  }
  function recount() {
    board.querySelectorAll('.kb-col').forEach(function (col) {
      var list = col.querySelector('.kb-list');
      var n = list.querySelectorAll('.kb-card').length;
      col.querySelector('[data-count]').textContent = n;
      var vazio = list.querySelector('[data-empty]');
      if (n === 0 && !vazio) { var d = document.createElement('div'); d.className = 'kb-empty'; d.setAttribute('data-empty', ''); d.textContent = 'Nenhuma matéria'; list.appendChild(d); }
      if (n > 0 && vazio) { vazio.remove(); }
    });
  }

  function mover(card, destino, forcar, origemLista, origemSelect) {
    var origem = card.getAttribute('data-status');
    if (!destino || destino === origem) { return; }
    card.classList.add('is-busy');
    var corpo = new URLSearchParams();
    corpo.set('csrf_token', csrf); corpo.set('id', card.getAttribute('data-id')); corpo.set('status', destino);
    if (forcar) { corpo.set('forcar', '1'); }
    fetch(apiUrl, { method: 'POST', body: corpo, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        card.classList.remove('is-busy');
        if (res.ok) {
          var lista = board.querySelector('.kb-col[data-status="' + destino + '"] .kb-list');
          lista.insertBefore(card, lista.firstChild);
          card.setAttribute('data-status', destino);
          var sel = card.querySelector('[data-move]');
          if (sel) { sel.value = ''; Array.prototype.forEach.call(sel.options, function (o) { if (o.value) { o.hidden = (o.value === destino); } }); var oo = Array.prototype.find.call(sel.options, function (o) { return o.value === origem; }); if (oo) { oo.hidden = false; } }
          if (res.checklist) {
            var c = card.querySelector('[data-check]');
            if (c) { c.innerHTML = '<span class="badge ' + (res.checklist.bloqueios ? 'badge--bad' : 'badge--ok') + '">Checklist ' + res.checklist.ok + '/' + res.checklist.total + '</span>'; }
          }
          recount();
          aviso('ok', 'Matéria movida para "' + (res.rotulo || destino) + '".');
        } else if (res.pode_forcar && res.bloqueios && res.bloqueios.length) {
          if (confirm('Pendências obrigatórias:\n\n- ' + res.bloqueios.join('\n- ') + '\n\nMover mesmo assim? Isso ficará registrado na auditoria.')) {
            mover(card, destino, true);
          } else { if (origemSelect) { origemSelect.value = ''; } }
        } else {
          if (origemSelect) { origemSelect.value = ''; }
          aviso('bad', res.erro || 'Não foi possível mover a matéria.');
        }
      })
      .catch(function () {
        card.classList.remove('is-busy');
        if (origemSelect) { origemSelect.value = ''; }
        aviso('bad', 'Falha de conexão. A matéria não foi movida.');
      });
  }

  board.addEventListener('dragstart', function (e) {
    var card = e.target.closest ? e.target.closest('.kb-card') : null;
    if (!card || card.getAttribute('draggable') !== 'true') { return; }
    dragging = card; card.classList.add('is-dragging');
    e.dataTransfer.effectAllowed = 'move';
    try { e.dataTransfer.setData('text/plain', card.getAttribute('data-id')); } catch (err) {}
  });
  board.addEventListener('dragend', function () {
    if (dragging) { dragging.classList.remove('is-dragging'); }
    dragging = null;
    board.querySelectorAll('.kb-col.is-over').forEach(function (c) { c.classList.remove('is-over'); });
  });
  board.addEventListener('dragover', function (e) {
    var col = e.target.closest ? e.target.closest('.kb-col') : null;
    if (!col || !dragging) { return; }
    e.preventDefault();
    board.querySelectorAll('.kb-col.is-over').forEach(function (c) { if (c !== col) { c.classList.remove('is-over'); } });
    col.classList.add('is-over');
  });
  board.addEventListener('drop', function (e) {
    var col = e.target.closest ? e.target.closest('.kb-col') : null;
    if (!col || !dragging) { return; }
    e.preventDefault();
    col.classList.remove('is-over');
    mover(dragging, col.getAttribute('data-status'), false);
  });
  board.addEventListener('change', function (e) {
    var sel = e.target.closest ? e.target.closest('[data-move]') : null;
    if (!sel || !sel.value) { return; }
    mover(sel.closest('.kb-card'), sel.value, false, null, sel);
  });
})();
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
