<?php
/**
 * O FAROL - Gestão da Página Inicial
 * Ativação/desativação dos módulos da capa + pré-visualização real do portal.
 */
declare(strict_types=1);
$admin_title = "Página inicial";
$admin_breadcrumb = "Página inicial";
require_once __DIR__ . '/header.php';
require_once __DIR__ . '/../includes/home-data.php';

$pdo = getDBConnection();
$mensagem = '';
$erro = '';

// Definição dos módulos gerenciáveis da Homepage
$modulos_definicao = [
    'modulo_cabecalho'    => ['nome' => 'Cabeçalho institucional', 'desc' => 'Logo, menu e pesquisa', 'destaque' => false],
    'modulo_manchete'     => ['nome' => 'Manchete principal', 'desc' => 'Principal chamada da capa do jornal', 'destaque' => true],
    'modulo_destaques'    => ['nome' => 'Notícias em destaque', 'desc' => 'Conteúdo automático da editoria', 'destaque' => false],
    'modulo_ciencia'      => ['nome' => 'Ciência e Prática Técnica', 'desc' => 'Conteúdo automático da editoria', 'destaque' => false],
    'modulo_jogos'        => ['nome' => 'Jogos Escolares', 'desc' => 'Conteúdo automático da editoria', 'destaque' => false],
    'modulo_cultura'      => ['nome' => 'Cultura e Empreendedorismo', 'desc' => 'Conteúdo automático da editoria', 'destaque' => false],
    'modulo_opiniao'      => ['nome' => 'Coluna de Opinião & Flagrantes', 'desc' => 'Conteúdo reflexivo e visual da semana', 'destaque' => false],
    'modulo_clube_livro'  => ['nome' => 'Clube do Livro', 'desc' => 'Obra do mês e resenhas na sidebar', 'destaque' => false],
    'modulo_processos'    => ['nome' => 'Processos Seletivos', 'desc' => 'Calendário e prazos acadêmicos', 'destaque' => false],
    'modulo_enquete'      => ['nome' => 'Enquetes', 'desc' => 'Voz do Aluno e participação da comunidade', 'destaque' => false],
    'modulo_banner_pauta' => ['nome' => 'Banner de Envio de Pautas', 'desc' => 'Faixa inferior de incentivo à participação', 'destaque' => false]
];

// Salvar alterações de ativação/desativação de módulos
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar_homepage'])) {
    if ($pdo) {
        try {
            $stmt = $pdo->prepare("INSERT INTO configuracoes (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
            foreach (array_keys($modulos_definicao) as $chave) {
                $valor = isset($_POST[$chave]) ? '1' : '0';
                $stmt->execute([$chave, $valor]);
                $ini = trim((string)($_POST[$chave . '_inicio'] ?? ''));
                $fim = trim((string)($_POST[$chave . '_fim'] ?? ''));
                $stmt->execute([$chave . '_inicio', preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini) ? $ini : '']);
                $stmt->execute([$chave . '_fim', preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim) ? $fim : '']);
            }
            // Ordem dos blocos (valida contra a lista oficial)
            $ordem_nova = implode(',', home_ordem_blocos((string)($_POST['home_ordem'] ?? '')));
            $stmt->execute(['home_ordem', $ordem_nova]);

            // Manchete principal escolhida diretamente
            $mancheteId = (int)($_POST['manchete_id'] ?? 0);
            if ($mancheteId > 0) {
                $pdo->prepare("UPDATE noticias SET posicao_homepage = 'nenhuma' WHERE posicao_homepage = 'manchete_hero' AND id <> ?")->execute([$mancheteId]);
                $pdo->prepare("UPDATE noticias SET posicao_homepage = 'manchete_hero' WHERE id = ? AND status = 'publicado'")->execute([$mancheteId]);
            }

            log_audit('home_ordem', 'configuracoes', null, 'Página inicial atualizada. Ordem: ' . $ordem_nova);
            $mensagem = "Estrutura da página inicial atualizada e publicada com sucesso!";
        } catch (Exception $e) {
            $erro = farol_erro_seguro($e, "Erro ao salvar configurações.");
        }
    } else {
        $mensagem = "Alterações registradas com sucesso no modo demonstração!";
    }
}

// Recarrega configurações atualizadas
$settings = get_site_settings();
$icones_mod = [
    'modulo_jogos' => 'trophy', 
    'modulo_manchete' => 'newspaper', 'modulo_destaques' => 'news', 'modulo_clube_livro' => 'news',
    'modulo_processos' => 'calendar', 'modulo_enquete' => 'chart', 'modulo_banner_pauta' => 'inbox', 'modulo_opiniao' => 'message'
];
$ativos = 0;
foreach (array_keys($modulos_definicao) as $kk) {
    if (!empty($settings[$kk])) {
        $ativos++;
    }
}
?>

<form method="POST" action="">
  <?= ui_page_header('Página inicial', 'Defina quais módulos aparecem na capa do jornal.',
      '<a href="' . BASE_URL . '/index.php" target="_blank" rel="noopener" class="btn">' . ui_icon('eye') . ' Abrir o jornal</a>'
      . '<button type="submit" name="salvar_homepage" value="1" class="btn btn--primary">' . ui_icon('save') . ' Publicar alterações</button>') ?>

  <?= ui_alerts($mensagem, $erro) ?>

  <?php
    $noticias_pub = [];
    $manchete_atual_id = 0;
    if ($pdo) {
        try {
            $noticias_pub = $pdo->query("SELECT id, titulo, posicao_homepage FROM noticias WHERE status = 'publicado' ORDER BY publicado_em DESC LIMIT 60")->fetchAll();
            foreach ($noticias_pub as $np) {
                if (($np['posicao_homepage'] ?? '') === 'manchete_hero') {
                    $manchete_atual_id = (int)$np['id'];
                    break;
                }
            }
        } catch (Throwable $e) {}
    }
  ?>
  <div class="card" style="margin-bottom:20px">
    <div class="card__head">
      <h2 class="card__title">Manchete principal da capa</h2>
    </div>
    <div class="card__body">
      <div class="field" style="margin:0">
        <label class="label" for="select-manchete-id">Escolha qual reportagem publicada ocupa o destaque principal</label>
        <select name="manchete_id" id="select-manchete-id" class="select">
          <option value="0">— Manter automática (mais recente) —</option>
          <?php foreach ($noticias_pub as $np): ?>
            <option value="<?= (int)$np['id'] ?>" <?= (int)$np['id'] === $manchete_atual_id ? 'selected' : '' ?>>
              <?= e((string)$np['titulo']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </div>

  <?php $ordem_atual = home_ordem_blocos((string)($settings['home_ordem'] ?? '')); $blocos_def = home_blocos_disponiveis(); ?>
  <div class="card card--flush" style="margin-bottom:20px">
    <div class="card__head">
      <div>
        <div class="card__title">Ordem dos blocos da capa</div>
        <div class="card__sub">Arraste pelo ícone <strong>⋮⋮</strong> (ou use as setas) para decidir o que aparece primeiro. Blocos sem conteúdo ou desativados somem sozinhos.</div>
      </div>
    </div>
    <input type="hidden" name="home_ordem" id="home-ordem" value="<?= e(implode(',', $ordem_atual)) ?>">
    <ol id="lista-blocos" style="list-style:none;margin:0;padding:0">
      <?php foreach ($ordem_atual as $i => $chave_bloco): [$rot_b, $desc_b] = $blocos_def[$chave_bloco]; ?>
        <li class="module-row" draggable="true" data-bloco="<?= e($chave_bloco) ?>" style="cursor:grab;background:var(--surface)">
          <div class="module-row__icon" aria-hidden="true"><?= ui_icon('grip') ?></div>
          <div class="grow">
            <div class="strong"><span class="js-pos"><?= $i + 1 ?></span>. <?= e($rot_b) ?></div>
            <div class="cell__meta truncate-1"><?= e($desc_b) ?></div>
          </div>
          <span class="row" style="gap:4px">
            <button type="button" class="icon-btn icon-btn--sm" data-mover="-1" aria-label="Mover <?= e($rot_b) ?> para cima">↑</button>
            <button type="button" class="icon-btn icon-btn--sm" data-mover="1" aria-label="Mover <?= e($rot_b) ?> para baixo">↓</button>
          </span>
        </li>
      <?php endforeach; ?>
    </ol>
    <div class="card__foot"><span>A nova ordem só vale depois de clicar em “Publicar alterações”.</span></div>
  </div>

  <div class="split" style="grid-template-columns: minmax(0, 5fr) minmax(0, 7fr)">
    <div class="card card--flush">
      <div class="card__head">
        <div>
          <div class="card__title">Estrutura da página</div>
          <div class="card__sub"><?= $ativos ?> de <?= count($modulos_definicao) ?> módulos ativos</div>
        </div>
      </div>
      <?php foreach ($modulos_definicao as $chave => $mod): ?>
        <?php $ativo = !empty($settings[$chave]); ?>
        <div class="module-row">
          <div class="module-row__icon"><?= ui_icon($icones_mod[$chave] ?? 'layout') ?></div>
          <div class="grow">
            <div class="strong"><?= e($mod['nome']) ?> <?php if (!empty($mod['destaque'])): ?><?= ui_badge('Destaque', 'accent') ?><?php endif; ?></div>
            <div class="cell__meta truncate-1"><?= e($mod['desc']) ?></div>
          </div>
          <label class="switch" title="<?= e($mod['nome']) ?>">
            <input type="checkbox" name="<?= e($chave) ?>" value="1" <?= $ativo ? 'checked' : '' ?> aria-label="Exibir <?= e($mod['nome']) ?>">
            <i></i>
          </label>
        </div>
      <?php endforeach; ?>
      <div class="card__foot"><span>As alterações só valem depois de clicar em “Publicar alterações”.</span></div>
    </div>

    <div class="card sticky-panel">
      <div class="card__head">
        <div>
          <div class="card__title">Pré-visualização</div>
          <div class="card__sub">Versão publicada do portal (1440 px)</div>
        </div>
      </div>
      <div class="card__body">
        <div class="device">
          <div class="device__bar"><i></i><i></i><i></i><span>Capa do jornal</span></div>
          <div class="device__view" data-device>
            <iframe src="<?= BASE_URL ?>/index.php" title="Pré-visualização do jornal" loading="lazy" tabindex="-1"></iframe>
          </div>
        </div>
      </div>
    </div>
  </div>
</form>

<script>
(function () {
  var lista = document.getElementById('lista-blocos');
  var campo = document.getElementById('home-ordem');
  if (!lista) { return; }
  var arrastado = null;
  function atualizar() {
    var itens = lista.querySelectorAll('[data-bloco]');
    var ordem = [];
    Array.prototype.forEach.call(itens, function (li, i) {
      ordem.push(li.getAttribute('data-bloco'));
      li.querySelector('.js-pos').textContent = i + 1;
    });
    campo.value = ordem.join(',');
  }
  lista.addEventListener('dragstart', function (e) {
    arrastado = e.target.closest('[data-bloco]');
    if (arrastado) { arrastado.style.opacity = '.5'; e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', arrastado.getAttribute('data-bloco')); } catch (x) {} }
  });
  lista.addEventListener('dragend', function () { if (arrastado) { arrastado.style.opacity = ''; } arrastado = null; atualizar(); });
  lista.addEventListener('dragover', function (e) {
    e.preventDefault();
    var alvo = e.target.closest('[data-bloco]');
    if (!alvo || !arrastado || alvo === arrastado) { return; }
    var r = alvo.getBoundingClientRect();
    lista.insertBefore(arrastado, (e.clientY - r.top) > r.height / 2 ? alvo.nextSibling : alvo);
  });
  lista.addEventListener('click', function (e) {
    var b = e.target.closest('[data-mover]');
    if (!b) { return; }
    var li = b.closest('[data-bloco]');
    var dir = parseInt(b.getAttribute('data-mover'), 10);
    if (dir < 0 && li.previousElementSibling) { lista.insertBefore(li, li.previousElementSibling); }
    if (dir > 0 && li.nextElementSibling) { lista.insertBefore(li.nextElementSibling, li); }
    atualizar();
    b.focus();
  });
})();
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
