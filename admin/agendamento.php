<?php
/**
 * O FAROL - Agendamento de Publicações
 * Planejamento de reportagens com data e hora programada para publicação automática.
 */
declare(strict_types=1);
$admin_title = "Agendamento";
$admin_breadcrumb = "Agendamento de publicações";
require_once __DIR__ . '/header.php';

$pdo = getDBConnection();
$mensagem = '';
$erro = '';
farol_flash_ler($mensagem, $erro);
$erro_carga = '';

// Ação de agendamento rápido ou alteração de data
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['agendar_noticia'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = "Sessão inválida ou expirada. Tente novamente.";
    } else {
        $noticia_id = (int)($_POST['noticia_id'] ?? 0);
        $data_agendada = trim($_POST['agendado_para'] ?? '');

        $ts_agenda = $data_agendada !== '' ? strtotime($data_agendada) : false;

        if ($noticia_id <= 0 || empty($data_agendada)) {
            $erro = "Selecione a notícia e informe a data/hora para publicação.";
        } elseif ($ts_agenda === false) {
            $erro = "Data e hora inválidas.";
        } elseif ($ts_agenda <= time()) {
            $erro = "Escolha uma data e hora futuras para agendar a publicação.";
        } elseif ($pdo) {
            try {
                $data_sql = date('Y-m-d H:i:s', $ts_agenda);
                $pdo->prepare("UPDATE noticias SET agendado_para = ? WHERE id = ?")->execute([$data_sql, $noticia_id]);
                // Passa pelas permissões e pelo checklist de publicação
                $res = farol_mudar_status($pdo, $noticia_id, 'agendado', false);
                if ($res['ok']) {
                    log_audit('agendar_noticia', 'noticias', $noticia_id, "Notícia agendada para {$data_sql}");
                    $mensagem = "Publicação programada com sucesso!";
                } else {
                    $pdo->prepare("UPDATE noticias SET agendado_para = NULL WHERE id = ? AND status <> 'agendado'")->execute([$noticia_id]);
                    $erro = ($res['erro'] ?? 'Não foi possível agendar.') . (!empty($res['pode_forcar']) ? ' Resolva as pendências no editor (a chefia pode ignorá-las por lá).' : '');
                }
            } catch (Exception $e) {
                $erro = farol_erro_seguro($e, "Não foi possível agendar a notícia.");
            }
        }
    }
}

// Ação de cancelar agendamento (volta para rascunho)
$ap = farol_acao_post();
if ($ap && $ap['acao'] === 'cancelar' && $pdo) {
    if (!$ap['csrf_ok']) {
        $erro = "Sessão inválida ou expirada. Tente novamente.";
    } else {
        try {
            $cancId = $ap['id'];
            $res = farol_mudar_status($pdo, $cancId, 'rascunho', false);
            if ($res['ok']) {
                log_audit('cancelar_agendamento', 'noticias', $cancId, "Agendamento cancelado; retornou a rascunho");
                farol_flash('ok', "Agendamento cancelado. A matéria retornou para rascunho.");
                farol_redirecionar_mesma_pagina();
            } else {
                $erro = $res['erro'] ?? 'Não foi possível cancelar o agendamento.';
            }
        } catch (Exception $e) {
            $erro = farol_erro_seguro($e, "Não foi possível cancelar o agendamento.");
        }
    }
}

// Consultar matérias agendadas
$agendadas = [];
$elegiveis = [];

if ($pdo) {
    try {
        $stmtAg = $pdo->query("SELECT n.*, c.nome as categoria_nome,
                               COALESCE((SELECT a.nome FROM autores a JOIN noticia_autores na ON a.id = na.autor_id WHERE na.noticia_id = n.id LIMIT 1), 'Redação') as autor_nome
                               FROM noticias n
                               JOIN categorias c ON n.categoria_id = c.id
                               WHERE n.status = 'agendado'
                               ORDER BY n.agendado_para ASC");
        $agendadas = $stmtAg->fetchAll();

        // Matérias que podem ser agendadas (rascunhos, em revisão ou aprovadas)
        $stmtEl = $pdo->query("SELECT id, titulo FROM noticias WHERE status IN ('rascunho', 'revisao', 'aprovado') ORDER BY id DESC LIMIT 50");
        $elegiveis = $stmtEl->fetchAll();
    } catch (Exception $e) {
        $erro_carga = farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }
}
?>

<?= ui_page_header('Agendamento de publicações', 'Programe matérias para serem publicadas automaticamente na data e hora desejadas.',
    '<button type="button" class="btn btn--primary" data-modal-open="modal-novo-agendamento">' . ui_icon('plus') . ' Novo agendamento</button>') ?>

<?= ui_alerts($mensagem, $erro) ?>
<?php if ($erro_carga !== ''): ?><?= ui_load_error($erro_carga) ?><?php endif; ?>

<?php if (empty($agendadas)): ?>
  <div class="card">
    <?= ui_empty('calendar', 'Nenhuma matéria agendada', 'Não há matérias com publicação programada no momento.',
        '<button type="button" class="btn btn--primary" data-modal-open="modal-novo-agendamento">' . ui_icon('plus') . ' Agendar reportagem</button>') ?>
  </div>
<?php else: ?>
  <div class="card card--flush">
    <div class="tbl-wrap">
      <table class="tbl" style="min-width:760px">
        <thead>
          <tr>
            <th>Matéria</th>
            <th>Categoria</th>
            <th>Autor</th>
            <th>Data e hora programadas</th>
            <th>Status</th>
            <th class="t-right">Ações</th>
          </tr>
        </thead>
        <tbody>
          <?php
          $meses_ag = ['', 'JAN', 'FEV', 'MAR', 'ABR', 'MAI', 'JUN', 'JUL', 'AGO', 'SET', 'OUT', 'NOV', 'DEZ'];
          foreach ($agendadas as $ag):
            $ts_ag = !empty($ag['agendado_para']) ? strtotime((string)$ag['agendado_para']) : false;
          ?>
            <tr>
              <td>
                <div class="cell">
                  <?php if ($ts_ag): ?>
                    <div class="date-chip"><b><?= date('d', $ts_ag) ?></b><span><?= $meses_ag[(int)date('n', $ts_ag)] ?></span></div>
                  <?php endif; ?>
                  <div style="min-width:0">
                    <a href="<?= BASE_URL ?>/admin/editor.php?id=<?= (int)$ag['id'] ?>" class="cell__title clamp-2"><?= e($ag['titulo']) ?></a>
                    <div class="cell__meta truncate-1">/noticia/<?= e($ag['slug']) ?></div>
                  </div>
                </div>
              </td>
              <td class="t-nowrap"><?= e($ag['categoria_nome']) ?></td>
              <td class="t-nowrap">
                <div class="cell"><span class="avatar avatar--sm avatar--soft"><?= e(ui_initials($ag['autor_nome'])) ?></span><?= e($ag['autor_nome']) ?></div>
              </td>
              <td class="t-nowrap strong" style="font-variant-numeric:tabular-nums">
                <?= $ts_ag ? date('d/m/Y · H:i', $ts_ag) : '—' ?>
              </td>
              <td><?= ui_news_status('agendado') ?></td>
              <td class="t-right t-nowrap">
                <span class="row-actions">
                  <a href="<?= BASE_URL ?>/admin/editor.php?id=<?= (int)$ag['id'] ?>" class="icon-btn icon-btn--sm" title="Editar no editor" aria-label="Editar"><?= ui_icon('pen') ?></a>
                  <?= ui_acao_post('cancelar', (int)$ag['id'], 'Cancelar', 'btn btn--sm btn--ghost', [
                      'data-confirm' => 'A publicação programada será cancelada e a matéria voltará para rascunho.',
                      'data-confirm-title' => 'Cancelar agendamento?',
                      'data-confirm-ok' => 'Cancelar agendamento',
                  ]) ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="card__foot">
      <span><?= count($agendadas) ?> matéria<?= count($agendadas) === 1 ? '' : 's' ?> agendada<?= count($agendadas) === 1 ? '' : 's' ?></span>
    </div>
  </div>
<?php endif; ?>

<!-- MODAL NOVO AGENDAMENTO -->
<div id="modal-novo-agendamento" class="modal" role="dialog" aria-modal="true" aria-labelledby="titulo-agendamento">
  <form method="POST" action="" class="modal__panel">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <div class="modal__head">
      <h3 class="modal__title" id="titulo-agendamento">Agendar publicação de matéria</h3>
      <button type="button" class="icon-btn icon-btn--sm" data-modal-close aria-label="Fechar"><?= ui_icon('x') ?></button>
    </div>

    <div class="modal__body stack stack--sm">
      <div class="field">
        <label class="label" for="ag-noticia">Selecione a reportagem *</label>
        <?php if (!empty($elegiveis)): ?>
          <select name="noticia_id" id="ag-noticia" required class="select">
            <option value="">Selecione uma matéria...</option>
            <?php foreach ($elegiveis as $el): ?>
              <option value="<?= (int)$el['id'] ?>">#<?= (int)$el['id'] ?> — <?= e($el['titulo']) ?></option>
            <?php endforeach; ?>
          </select>
        <?php else: ?>
          <p class="hint">Nenhuma matéria elegível encontrada (crie um rascunho primeiro).</p>
        <?php endif; ?>
      </div>

      <div class="field">
        <label class="label" for="ag-data">Data e hora para publicação *</label>
        <input type="datetime-local" id="ag-data" name="agendado_para" required value="<?= date('Y-m-d\TH:i', strtotime('+1 day 08:00')) ?>" class="input">
      </div>
    </div>

    <div class="modal__foot">
      <button type="button" class="btn" data-modal-close>Cancelar</button>
      <button type="submit" name="agendar_noticia" value="1" class="btn btn--primary">Confirmar agendamento</button>
    </div>
  </form>
</div>

<?= ui_form_acao_post() ?>
<?php require_once __DIR__ . '/footer.php'; ?>