<?php
/**
 * O FAROL - Montar edição
 * Escolhe e ordena as matérias de uma edição e abre a versão de impressão (PDF pelo navegador).
 */
declare(strict_types=1);
$admin_title = "Montar edição";
$admin_breadcrumb = "Montar edição";
require_once __DIR__ . '/header.php';

$pdo = getDBConnection();
$id = (int)($_GET['id'] ?? 0);
$mensagem = (string)($_GET['msg'] ?? '');
$erro = '';

if (!$pdo || $id <= 0) {
    header('Location: ' . BASE_URL . '/admin/edicoes.php');
    exit;
}

$st = $pdo->prepare("SELECT * FROM edicoes WHERE id = ?");
$st->execute([$id]);
$edicao = $st->fetch();
if (!$edicao) {
    header('Location: ' . BASE_URL . '/admin/edicoes.php');
    exit;
}

// ---------- Salvar ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = 'Sessão inválida ou expirada. Tente novamente.';
    } else {
        try {
            $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($_POST['incluidas'] ?? ''))))));
            $pdo->beginTransaction();
            // Remove da edição o que saiu da lista
            $atuais = $pdo->prepare("SELECT id FROM noticias WHERE edicao_id = ?");
            $atuais->execute([$id]);
            foreach ($atuais->fetchAll(PDO::FETCH_COLUMN) as $nid) {
                if (!in_array((int)$nid, $ids, true)) {
                    $pdo->prepare("UPDATE noticias SET edicao_id = NULL, ordem_edicao = NULL WHERE id = ?")->execute([(int)$nid]);
                }
            }
            // Inclui e ordena (somente matérias que existem e não são rascunho)
            $upd = $pdo->prepare("UPDATE noticias SET edicao_id = ?, ordem_edicao = ? WHERE id = ? AND status IN ('publicado','aprovado','agendado','revisao')");
            foreach ($ids as $pos => $nid) {
                $upd->execute([$id, $pos + 1, $nid]);
            }
            if (!empty($_POST['marcar_atual'])) {
                $pdo->exec("UPDATE edicoes SET destaque = 0");
                $pdo->prepare("UPDATE edicoes SET destaque = 1 WHERE id = ?")->execute([$id]);
            }
            $pdo->commit();
            log_audit('edicao_montada', 'edicoes', $id, "Edição nº {$edicao['numero']} montada com " . count($ids) . ' matéria(s)');
            header('Location: ' . BASE_URL . '/admin/edicao-montar.php?id=' . $id . '&msg=' . urlencode('Edição salva com ' . count($ids) . ' matéria(s).'));
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $erro = farol_erro_seguro($e, 'Não foi possível salvar a edição.');
        }
    }
}

// ---------- Dados ----------
$incluidas = [];
$disponiveis = [];
$mes_ref = date('Y-m', strtotime((string)$edicao['data_publicacao']));
try {
    $q = $pdo->prepare("SELECT n.id, n.titulo, n.status, n.publicado_em, n.imagem_capa, c.nome AS categoria,
                               (SELECT GROUP_CONCAT(a.nome SEPARATOR ', ') FROM autores a JOIN noticia_autores na ON a.id = na.autor_id WHERE na.noticia_id = n.id) AS autores
                        FROM noticias n JOIN categorias c ON c.id = n.categoria_id
                        WHERE n.edicao_id = ? ORDER BY COALESCE(n.ordem_edicao, 9999), n.id");
    $q->execute([$id]);
    $incluidas = $q->fetchAll();

    $mostrar_todas = ($_GET['todas'] ?? '') === '1';
    $q = $pdo->prepare("SELECT n.id, n.titulo, n.status, n.publicado_em, c.nome AS categoria, n.edicao_id,
                               (SELECT GROUP_CONCAT(a.nome SEPARATOR ', ') FROM autores a JOIN noticia_autores na ON a.id = na.autor_id WHERE na.noticia_id = n.id) AS autores
                        FROM noticias n JOIN categorias c ON c.id = n.categoria_id
                        WHERE n.status IN ('publicado','aprovado','agendado') AND (n.edicao_id IS NULL" . ($mostrar_todas ? " OR n.edicao_id <> ?" : "") . ")
                        ORDER BY n.publicado_em DESC, n.id DESC LIMIT 200");
    $q->execute($mostrar_todas ? [$id] : []);
    $disponiveis = $q->fetchAll();
} catch (Exception $e) {
    $erro = $erro ?: farol_erro_seguro($e, 'Falha ao consultar as matérias.');
}
$mostrar_todas = $mostrar_todas ?? false;
$ids_incluidos = array_map(static fn($r) => (int)$r['id'], $incluidas);
?>
<?= ui_page_header('Montar edição nº ' . (int)$edicao['numero'], (string)$edicao['titulo'] . ' · ' . (string)$edicao['mes_ano'],
    '<a class="btn" href="' . BASE_URL . '/admin/edicoes.php">&larr; Edições</a>'
    . '<a class="btn" href="' . BASE_URL . '/admin/edicao-impressao.php?id=' . $id . '" target="_blank" rel="noopener">' . ui_icon('download') . ' Versão para impressão / PDF</a>') ?>

<?= ui_alerts($mensagem, $erro) ?>

<form method="POST" id="form-edicao">
  <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
  <input type="hidden" name="incluidas" id="campo-incluidas" value="<?= e(implode(',', $ids_incluidos)) ?>">

  <div class="split split--even">
    <div class="card card--flush">
      <div class="card__head">
        <div><div class="card__title">Matérias disponíveis</div><div class="card__sub">Publicadas, aprovadas ou agendadas<?= $mostrar_todas ? '' : ' e ainda sem edição' ?></div></div>
        <span class="row" style="gap:8px">
          <button type="button" class="btn btn--sm" id="btn-add-mes" title="Adiciona as matérias publicadas no mês da edição"><?= ui_icon('plus', 'ic--sm') ?> Todas de <?= e(date('m/Y', strtotime($mes_ref . '-01'))) ?></button>
          <a class="btn btn--sm btn--ghost" href="?id=<?= $id ?><?= $mostrar_todas ? '' : '&todas=1' ?>"><?= $mostrar_todas ? 'Só sem edição' : 'Incluir de outras edições' ?></a>
        </span>
      </div>
      <ul id="lista-disponiveis" style="list-style:none;margin:0;padding:0;max-height:560px;overflow:auto">
        <?php foreach ($disponiveis as $n): if (in_array((int)$n['id'], $ids_incluidos, true)) { continue; } ?>
          <li class="module-row" data-id="<?= (int)$n['id'] ?>" data-mes="<?= e($n['publicado_em'] ? date('Y-m', strtotime((string)$n['publicado_em'])) : '') ?>" data-titulo="<?= e($n['titulo']) ?>" data-cat="<?= e($n['categoria']) ?>" data-status="<?= e($n['status']) ?>">
            <div class="grow">
              <div class="strong"><?= e($n['titulo']) ?></div>
              <div class="cell__meta"><?= e($n['categoria']) ?> · <?= e($n['autores'] ?: 'sem autor') ?> · <?= e(farol_rotulo_status((string)$n['status'])) ?><?= !empty($n['edicao_id']) ? ' · já em outra edição' : '' ?></div>
            </div>
            <button type="button" class="btn btn--sm" data-add><?= ui_icon('plus', 'ic--sm') ?> Adicionar</button>
          </li>
        <?php endforeach; ?>
      </ul>
      <div class="card__foot" id="vazio-disponiveis" style="display:none"><span>Nenhuma matéria disponível.</span></div>
    </div>

    <div class="card card--flush">
      <div class="card__head">
        <div><div class="card__title">Nesta edição (<span id="contador">0</span>)</div><div class="card__sub">A ordem daqui é a ordem do sumário e da versão impressa</div></div>
      </div>
      <ol id="lista-incluidas" style="list-style:none;margin:0;padding:0;max-height:560px;overflow:auto">
        <?php foreach ($incluidas as $n): ?>
          <li class="module-row" draggable="true" data-id="<?= (int)$n['id'] ?>" data-titulo="<?= e($n['titulo']) ?>" data-cat="<?= e($n['categoria']) ?>" data-status="<?= e($n['status']) ?>">
            <div class="module-row__icon" aria-hidden="true" style="cursor:grab"><?= ui_icon('grip') ?></div>
            <div class="grow"><div class="strong"><?= e($n['titulo']) ?></div><div class="cell__meta"><?= e($n['categoria']) ?> · <?= e($n['autores'] ?: 'sem autor') ?> · <?= e(farol_rotulo_status((string)$n['status'])) ?></div></div>
            <span class="row" style="gap:4px"><button type="button" class="icon-btn icon-btn--sm" data-mover="-1" aria-label="Subir">↑</button><button type="button" class="icon-btn icon-btn--sm" data-mover="1" aria-label="Descer">↓</button><button type="button" class="icon-btn icon-btn--sm icon-btn--danger" data-remover aria-label="Remover da edição">✕</button></span>
          </li>
        <?php endforeach; ?>
      </ol>
      <div class="card__foot" style="gap:12px;flex-wrap:wrap">
        <label class="check"><input type="checkbox" name="marcar_atual" value="1" <?= !empty($edicao['destaque']) ? 'checked' : '' ?>> Marcar como edição atual na capa</label>
        <button type="submit" class="btn btn--primary"><?= ui_icon('save', 'ic--sm') ?> Salvar edição</button>
      </div>
    </div>
  </div>
</form>

<script>
(function () {
  var disp = document.getElementById('lista-disponiveis');
  var inc = document.getElementById('lista-incluidas');
  var campo = document.getElementById('campo-incluidas');
  var rotulos = { publicado: 'Publicada', aprovado: 'Aprovada', agendado: 'Agendada', revisao: 'Em revisão' };
  var arrastado = null;

  function atualizar() {
    var ids = Array.prototype.map.call(inc.querySelectorAll('[data-id]'), function (li) { return li.getAttribute('data-id'); });
    campo.value = ids.join(',');
    document.getElementById('contador').textContent = ids.length;
    document.getElementById('vazio-disponiveis').style.display = disp.querySelector('[data-id]') ? 'none' : 'flex';
  }
  function esc(t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; }
  function moverParaEdicao(li) {
    var novo = document.createElement('li');
    novo.className = 'module-row'; novo.draggable = true;
    ['id', 'titulo', 'cat', 'status'].forEach(function (a) { novo.setAttribute('data-' + a, li.getAttribute('data-' + a)); });
    novo.innerHTML = '<div class="module-row__icon" aria-hidden="true" style="cursor:grab">⋮⋮</div><div class="grow"><div class="strong">' + esc(li.getAttribute('data-titulo')) + '</div><div class="cell__meta">' + esc(li.getAttribute('data-cat')) + ' · ' + esc(rotulos[li.getAttribute('data-status')] || '') + '</div></div>' +
      '<span class="row" style="gap:4px"><button type="button" class="icon-btn icon-btn--sm" data-mover="-1" aria-label="Subir">↑</button><button type="button" class="icon-btn icon-btn--sm" data-mover="1" aria-label="Descer">↓</button><button type="button" class="icon-btn icon-btn--sm icon-btn--danger" data-remover aria-label="Remover da edição">✕</button></span>';
    inc.appendChild(novo);
    li.remove();
  }
  disp.addEventListener('click', function (e) {
    var b = e.target.closest('[data-add]');
    if (b) { moverParaEdicao(b.closest('[data-id]')); atualizar(); }
  });
  document.getElementById('btn-add-mes').addEventListener('click', function () {
    var mes = <?= json_encode($mes_ref) ?>;
    Array.prototype.slice.call(disp.querySelectorAll('[data-id]')).forEach(function (li) {
      if (li.getAttribute('data-mes') === mes && li.getAttribute('data-status') === 'publicado') { moverParaEdicao(li); }
    });
    atualizar();
  });
  inc.addEventListener('click', function (e) {
    var li = e.target.closest('[data-id]');
    if (!li) { return; }
    var m = e.target.closest('[data-mover]');
    if (m) {
      var dir = parseInt(m.getAttribute('data-mover'), 10);
      if (dir < 0 && li.previousElementSibling) { inc.insertBefore(li, li.previousElementSibling); }
      if (dir > 0 && li.nextElementSibling) { inc.insertBefore(li.nextElementSibling, li); }
      atualizar(); m.focus(); return;
    }
    if (e.target.closest('[data-remover]')) {
      // volta para a lista de disponíveis
      var novo = document.createElement('li');
      novo.className = 'module-row';
      ['id', 'titulo', 'cat', 'status'].forEach(function (a) { novo.setAttribute('data-' + a, li.getAttribute('data-' + a)); });
      novo.setAttribute('data-mes', '');
      novo.innerHTML = '<div class="grow"><div class="strong">' + esc(li.getAttribute('data-titulo')) + '</div><div class="cell__meta">' + esc(li.getAttribute('data-cat')) + ' · ' + esc(rotulos[li.getAttribute('data-status')] || '') + '</div></div><button type="button" class="btn btn--sm" data-add>+ Adicionar</button>';
      disp.insertBefore(novo, disp.firstChild);
      li.remove(); atualizar();
    }
  });
  inc.addEventListener('dragstart', function (e) { arrastado = e.target.closest('[data-id]'); if (arrastado) { arrastado.style.opacity = '.5'; try { e.dataTransfer.setData('text/plain', arrastado.getAttribute('data-id')); } catch (x) {} } });
  inc.addEventListener('dragend', function () { if (arrastado) { arrastado.style.opacity = ''; } arrastado = null; atualizar(); });
  inc.addEventListener('dragover', function (e) {
    e.preventDefault();
    var alvo = e.target.closest('[data-id]');
    if (!alvo || !arrastado || alvo === arrastado) { return; }
    var r = alvo.getBoundingClientRect();
    inc.insertBefore(arrastado, (e.clientY - r.top) > r.height / 2 ? alvo.nextSibling : alvo);
  });
  atualizar();
})();
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
