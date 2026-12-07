<?php
/**
 * O FAROL - Gestão e Criação Avançada de Enquetes Escolares
 * Criação com opções dinâmicas, cores, escolha única/múltipla, categorias e controle de exibição.
 */
declare(strict_types=1);
$admin_title = "Enquetes";
$admin_breadcrumb = "Enquetes";
require_once __DIR__ . '/header.php';

$pdo = getDBConnection();
$mensagem = $_GET['msg'] ?? '';
$erro = $_GET['erro'] ?? '';
$erro_carga = '';

// 1. Criar nova enquete avançada via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['criar_enquete'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = "Sessão inválida ou expirada. Tente novamente.";
    } else {
        $pergunta = trim($_POST['pergunta'] ?? '');
        $descricao = trim($_POST['descricao'] ?? '');
        $categoria_tag = trim($_POST['categoria_tag'] ?? 'Geral');
        $permitir_multipla = isset($_POST['permitir_multipla']) ? 1 : 0;
        $max_escolhas = max(1, (int)($_POST['max_escolhas'] ?? 1));
        $exibir_resultados_apos = in_array($_POST['exibir_resultados_apos'] ?? '', ['sempre', 'apos_votar', 'apos_encerrar'], true) ? $_POST['exibir_resultados_apos'] : 'apos_votar';
        $destaque_sidebar = isset($_POST['destaque_sidebar']) ? 1 : 0;
        $data_encerramento = !empty($_POST['data_encerramento']) ? trim($_POST['data_encerramento']) : null;

        // Processa opções estruturadas enviadas dinamicamente
        $opcoes_array = array_filter(array_map('trim', (array)($_POST['opcoes_texto'] ?? [])));
        $cores_array = (array)($_POST['opcoes_cor'] ?? []);

        // Fallback: se o usuário usou o textarea rápido
        if (empty($opcoes_array) && !empty($_POST['opcoes_rapidas'])) {
            $linhas = explode("\n", trim($_POST['opcoes_rapidas']));
            foreach ($linhas as $l) {
                $t = trim($l);
                if (!empty($t)) $opcoes_array[] = $t;
            }
        }

        if (empty($pergunta)) {
            $erro = "A pergunta da enquete é obrigatória.";
        } elseif (count($opcoes_array) < 2) {
            $erro = "A enquete precisa de no mínimo duas opções de resposta.";
        } else {
            if ($pdo) {
                try {
                    $pdo->beginTransaction();

                    // Se esta for marcada como destaque da sidebar, desativa destaque das outras
                    if ($destaque_sidebar) {
                        $pdo->exec("UPDATE enquetes SET destaque_sidebar = 0");
                    }

                    $stmt = $pdo->prepare("INSERT INTO enquetes (pergunta, descricao, permitir_multipla, max_escolhas, exibir_resultados_apos, categoria_tag, destaque_sidebar, ativo, data_inicio, data_fim, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW(), ?, NOW())");
                    $stmt->execute([
                        $pergunta, $descricao, $permitir_multipla, $max_escolhas,
                        $exibir_resultados_apos, $categoria_tag, $destaque_sidebar, $data_encerramento
                    ]);
                    $enqueteId = (int)$pdo->lastInsertId();

                    $stmtOp = $pdo->prepare("INSERT INTO enquete_opcoes (enquete_id, opcao, votos_count, cor_destaque, ordem) VALUES (?, ?, 0, ?, ?)");
                    $ordem = 1;
                    $palette = ['#0f5368', '#a51f2a', '#15803d', '#ca8a04', '#475569', '#7c3aed'];

                    foreach ($opcoes_array as $idx => $textoOpcao) {
                        $corOpcao = !empty($cores_array[$idx]) ? $cores_array[$idx] : ($palette[$idx % count($palette)]);
                        $stmtOp->execute([$enqueteId, $textoOpcao, $corOpcao, $ordem++]);
                    }

                    $pdo->commit();
                    log_audit('criar_enquete', 'enquetes', $enqueteId, "Enquete '{$pergunta}' criada");
                    header('Location: ' . BASE_URL . '/admin/enquetes.php?msg=' . urlencode('Enquete criada e publicada com sucesso!'));
                    exit;
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $erro = farol_erro_seguro($e, "Erro ao cadastrar enquete.");
                }
            } else {
                $erro = "Banco de dados temporariamente inacessível.";
            }
        }
    }
}

// 2. Alternar status Ativa / Encerrada ou Destaque
$ap = farol_acao_post();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reabrir_enquete']) && $pdo) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = "Token de segurança inválido.";
    } else {
        $idReabrir = (int)($_POST['reabrir_id'] ?? 0);
        $novaPergunta = trim((string)($_POST['reabrir_pergunta'] ?? ''));
        $novaCat = trim((string)($_POST['reabrir_categoria'] ?? 'Geral'));
        $novoPrazo = trim((string)($_POST['reabrir_data_fim'] ?? ''));
        $novoDestaque = isset($_POST['reabrir_destaque']) ? 1 : 0;
        if ($idReabrir > 0 && $novaPergunta !== '') {
            try {
                if ($novoDestaque) {
                    $pdo->exec("UPDATE enquetes SET destaque_sidebar = 0");
                }
                $stR = $pdo->prepare("UPDATE enquetes SET pergunta = ?, categoria_tag = ?, data_fim = ?, destaque_sidebar = ?, ativo = 1 WHERE id = ?");
                $stR->execute([$novaPergunta, $novaCat !== '' ? $novaCat : 'Geral', $novoPrazo !== '' ? $novoPrazo : null, $novoDestaque, $idReabrir]);
                log_audit('reabrir_enquete', 'enquetes', $idReabrir, "Enquete #{$idReabrir} reaberta e atualizada");
                header('Location: ' . BASE_URL . '/admin/enquetes.php?msg=' . urlencode('Enquete reaberta e atualizada com sucesso!'));
                exit;
            } catch (Exception $e) {
                $erro = farol_erro_seguro($e, "Erro ao reabrir enquete.");
            }
        } else {
            $erro = "Informe a pergunta da enquete.";
        }
    }
}

if ($ap && in_array($ap['acao'], ['toggle_status', 'destacar', 'duplicar', 'zerar_votos', 'excluir'], true) && $pdo) {
    if (!$ap['csrf_ok']) {
        $erro = "Token de segurança inválido.";
    } else {
        $acao = $ap['acao'];
        $idAcao = $ap['id'];

        try {
            if ($acao === 'toggle_status') {
                $stmtT = $pdo->prepare("UPDATE enquetes SET ativo = 1 - ativo, data_fim = CASE WHEN ativo = 0 AND data_fim IS NOT NULL AND data_fim < CURDATE() THEN NULL ELSE data_fim END WHERE id = ?");
                $stmtT->execute([$idAcao]);
                header('Location: ' . BASE_URL . '/admin/enquetes.php?msg=' . urlencode('Status da enquete atualizado com sucesso!'));
                exit;
            } elseif ($acao === 'destacar') {
                $pdo->exec("UPDATE enquetes SET destaque_sidebar = 0");
                $stmtD = $pdo->prepare("UPDATE enquetes SET destaque_sidebar = 1, ativo = 1 WHERE id = ?");
                $stmtD->execute([$idAcao]);
                header('Location: ' . BASE_URL . '/admin/enquetes.php?msg=' . urlencode('Enquete definida como destaque principal na capa!'));
                exit;
            } elseif ($acao === 'duplicar') {
                $stOrig = $pdo->prepare("SELECT * FROM enquetes WHERE id = ? LIMIT 1");
                $stOrig->execute([$idAcao]);
                $orig = $stOrig->fetch();
                if ($orig) {
                    $stDup = $pdo->prepare("INSERT INTO enquetes (pergunta, descricao, permitir_multipla, max_escolhas, exibir_resultados_apos, categoria_tag, destaque_sidebar, ativo, data_inicio, data_fim, criado_em) VALUES (?, ?, ?, ?, ?, ?, 0, 1, NOW(), NULL, NOW())");
                    $stDup->execute([
                        $orig['pergunta'] . ' (Cópia)',
                        $orig['descricao'] ?? '',
                        (int)($orig['permitir_multipla'] ?? 0),
                        (int)($orig['max_escolhas'] ?? 1),
                        $orig['exibir_resultados_apos'] ?? 'apos_votar',
                        $orig['categoria_tag'] ?? 'Geral',
                    ]);
                    $novoId = (int)$pdo->lastInsertId();
                    $stOps = $pdo->prepare("SELECT opcao, cor_destaque, ordem FROM enquete_opcoes WHERE enquete_id = ? ORDER BY ordem ASC");
                    $stOps->execute([$idAcao]);
                    $stInsOp = $pdo->prepare("INSERT INTO enquete_opcoes (enquete_id, opcao, votos_count, cor_destaque, ordem) VALUES (?, ?, 0, ?, ?)");
                    foreach ($stOps->fetchAll() as $op) {
                        $stInsOp->execute([$novoId, $op['opcao'], $op['cor_destaque'], (int)$op['ordem']]);
                    }
                    log_audit('duplicar_enquete', 'enquetes', $novoId, "Enquete #{$idAcao} duplicada");
                }
                header('Location: ' . BASE_URL . '/admin/enquetes.php?msg=' . urlencode('Enquete duplicada com sucesso!'));
                exit;
            } elseif ($acao === 'zerar_votos') {
                $pdo->prepare("UPDATE enquete_opcoes SET votos_count = 0 WHERE enquete_id = ?")->execute([$idAcao]);
                log_audit('zerar_votos_enquete', 'enquetes', $idAcao, "Votos da enquete #{$idAcao} zerados");
                header('Location: ' . BASE_URL . '/admin/enquetes.php?msg=' . urlencode('Votos da enquete zerados com sucesso!'));
                exit;
            } elseif ($acao === 'excluir') {
                $stmtE = $pdo->prepare("DELETE FROM enquetes WHERE id = ?");
                $stmtE->execute([$idAcao]);
                log_audit('excluir_enquete', 'enquetes', $idAcao, "Enquete #{$idAcao} excluída");
                header('Location: ' . BASE_URL . '/admin/enquetes.php?msg=' . urlencode('Enquete excluída com sucesso!'));
                exit;
            }
        } catch (Exception $e) {
            $erro = farol_erro_seguro($e, "Erro ao executar ação.");
        }
    }
}

// 3. Consulta enquetes do banco com total de votos
$enquetes_tabela = [];
if ($pdo) {
    try {
        $stmt = $pdo->query("SELECT e.*, COALESCE(SUM(o.votos_count), 0) as total_votos, COUNT(o.id) as total_opcoes 
                             FROM enquetes e 
                             LEFT JOIN enquete_opcoes o ON e.id = o.enquete_id 
                             GROUP BY e.id 
                             ORDER BY e.destaque_sidebar DESC, e.id DESC");
        $bdEnquetes = $stmt->fetchAll();
        foreach ($bdEnquetes as $eq) {
            $isEncerrada = empty($eq['ativo']) || (!empty($eq['data_fim']) && strtotime($eq['data_fim'] . ' 23:59:59') < time());
            $status_txt = $isEncerrada ? 'Encerrada' : 'Ativa';

            $enquetes_tabela[] = [
                'id' => (int)$eq['id'],
                'pergunta' => $eq['pergunta'],
                'descricao' => $eq['descricao'] ?? '',
                'categoria_tag' => $eq['categoria_tag'] ?? 'Geral',
                'permitir_multipla' => (int)($eq['permitir_multipla'] ?? 0) === 1,
                'max_escolhas' => (int)($eq['max_escolhas'] ?? 1),
                'exibir_resultados_apos' => $eq['exibir_resultados_apos'] ?? 'apos_votar',
                'destaque_sidebar' => (int)($eq['destaque_sidebar'] ?? 0) === 1,
                'total_opcoes' => (int)$eq['total_opcoes'],
                'votos' => (string)($eq['total_votos'] ?? 0),
                'data' => !empty($eq['data_fim']) ? date('d/m/Y', strtotime($eq['data_fim'])) : 'Sem prazo',
                'status' => $status_txt
            ];
        }
    } catch (Exception $e) {
        $erro_carga = farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }
}

// Enquete exibida no painel de resultados (?ver=ID ou a de destaque / mais recente)
$ver_id = (int)($_GET['ver'] ?? 0);
$enquete_destaque = $enquetes_tabela[0] ?? null;
foreach ($enquetes_tabela as $eqt) {
    if ($ver_id > 0 && (int)$eqt['id'] === $ver_id) {
        $enquete_destaque = $eqt;
        break;
    }
}

$resultados_opcoes = [];
if ($enquete_destaque && $pdo) {
    try {
        $stmtOp = $pdo->prepare("SELECT opcao, votos_count, cor_destaque FROM enquete_opcoes WHERE enquete_id = ? ORDER BY ordem ASC");
        $stmtOp->execute([$enquete_destaque['id']]);
        $ops = $stmtOp->fetchAll();
        $totalV = array_sum(array_column($ops, 'votos_count')) ?: 1;
        foreach ($ops as $op) {
            $resultados_opcoes[] = [
                'opcao' => $op['opcao'],
                'cor' => $op['cor_destaque'] ?: '#0f5368',
                'votos' => (int)$op['votos_count'],
                'percentual' => round(($op['votos_count'] / $totalV) * 100)
            ];
        }
    } catch (Exception $e) {
        $erro_carga = $erro_carga ?: farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }
}
?>

<?= ui_page_header('Enquetes', 'Crie perguntas, defina regras de voto e acompanhe a participação da comunidade escolar.',
    '<div class="row row--wrap" style="gap:8px">' .
    '<button type="button" id="btn-gerar-enquete-ia" class="ed-btn-primary" onclick="abrirModalGerarEnquete()" style="height:36px;padding:0 14px;font-size:13px">' . ui_icon('chart', 'ic--sm') . '<span>Gerar enquete com IA</span></button>' .
    '<button type="button" class="btn btn--primary" data-modal-open="modal-nova-enquete">' . ui_icon('plus') . ' Nova enquete avançada</button>' .
    '</div>') ?>

<?= ui_alerts($mensagem, $erro) ?>
<?php if ($erro_carga !== ''): ?><?= ui_load_error($erro_carga) ?><?php endif; ?>

<?php if (empty($enquetes_tabela)): ?>
  <div class="card">
    <?= ui_empty('chart', 'Nenhuma enquete cadastrada', 'Crie uma pergunta para ouvir a comunidade escolar na seção Voz do Aluno.',
        '<div class="row row--wrap" style="gap:8px;justify-content:center">' .
        '<button type="button" class="ed-btn-primary" onclick="abrirModalGerarEnquete()" style="height:36px;padding:0 14px;font-size:13px">' . ui_icon('chart', 'ic--sm') . '<span>Gerar enquete com IA</span></button>' .
        '<button type="button" class="btn btn--primary" data-modal-open="modal-nova-enquete">' . ui_icon('plus') . ' Criar enquete</button>' .
        '</div>') ?>
  </div>
<?php else: ?>
  <div class="split split--wide">
    
    <!-- Tabela de Enquetes -->
    <div class="card card--flush">
      <div class="tbl-wrap">
        <table class="tbl" style="min-width:620px">
          <thead>
            <tr>
              <th>Pergunta &amp; Categoria</th>
              <th>Tipo de Voto</th>
              <th>Votos</th>
              <th>Prazo</th>
              <th>Status</th>
              <th class="t-right">Ações</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($enquetes_tabela as $eq): ?>
              <tr>
                <td>
                  <div style="min-width:0">
                    <div style="display:flex;align-items:center;gap:6px;margin-bottom:2px">
                      <span class="badge badge--brand badge--sm"><?= e($eq['categoria_tag']) ?></span>
                      <?php if ($eq['destaque_sidebar']): ?>
                        <span class="badge badge--ok badge--sm" title="Exibida na Capa do Portal">★ Capa</span>
                      <?php endif; ?>
                    </div>
                    <span class="cell__title clamp-2" style="font-weight:600"><?= e($eq['pergunta']) ?></span>
                    <span class="muted text-sm"><?= $eq['total_opcoes'] ?> opções de resposta</span>
                  </div>
                </td>
                <td class="t-nowrap">
                  <?php if ($eq['permitir_multipla']): ?>
                    <span class="badge badge--neutral">Múltipla (até <?= $eq['max_escolhas'] ?>)</span>
                  <?php else: ?>
                    <span class="muted text-sm">Escolha única</span>
                  <?php endif; ?>
                </td>
                <td class="strong" style="font-variant-numeric:tabular-nums"><?= e($eq['votos']) ?></td>
                <td class="t-nowrap muted"><?= e($eq['data']) ?></td>
                <td>
                  <?= $eq['status'] === 'Ativa' ? ui_badge('Ativa', 'ok') : ui_badge('Encerrada') ?>
                </td>
                <td class="t-right">
                  <span class="row-actions" style="display:inline-flex;gap:4px">
                    <?php if ($enquete_destaque && (int)$enquete_destaque['id'] === (int)$eq['id']): ?>
                      <span class="btn btn--sm btn--primary" style="pointer-events:none">Vendo</span>
                    <?php else: ?>
                      <a href="?ver=<?= (int)$eq['id'] ?>" class="btn btn--ghost btn--sm">Ver</a>
                    <?php endif; ?>

                    <?php if (!$eq['destaque_sidebar']): ?>
                      <?= ui_acao_post('destacar', (int)$eq['id'], ui_icon('star', 'ic--sm') . ' Destacar', 'btn btn--sm', ['title' => 'Definir como enquete da capa']) ?>
                    <?php endif; ?>

                    <?php if ($eq['status'] === 'Ativa'): ?>
                      <?= ui_acao_post('toggle_status', (int)$eq['id'], ui_icon('close', 'ic--sm') . ' Finalizar', 'btn btn--sm', [
                          'title' => 'Finalizar enquete',
                      ]) ?>
                    <?php else: ?>
                      <button type="button" class="btn btn--sm" title="Reabrir e editar prazo"
                              onclick="abrirModalReabrirEnquete(<?= (int)$eq['id'] ?>, <?= htmlspecialchars(json_encode((string)$eq['pergunta']), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode((string)($eq['categoria_tag'] ?? 'Geral')), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode((string)($eq['data_fim'] ?? '')), ENT_QUOTES, 'UTF-8') ?>, <?= !empty($eq['destaque_sidebar']) ? '1' : '0' ?>)">
                        <?= ui_icon('check', 'ic--sm') ?> Reabrir
                      </button>
                    <?php endif; ?>

                    <?= ui_acao_post('duplicar', (int)$eq['id'], ui_icon('copy', 'ic--sm') . ' Duplicar', 'btn btn--sm', ['title' => 'Criar cópia desta enquete']) ?>

                    <?= ui_acao_post('zerar_votos', (int)$eq['id'], ui_icon('restore', 'ic--sm') . ' Zerar', 'btn btn--sm', [
                        'title' => 'Zerar contagem de votos',
                        'data-confirm' => 'Todos os votos desta enquete serão zerados.',
                        'data-confirm-title' => 'Zerar votos?', 'data-confirm-ok' => 'Zerar',
                    ]) ?>

                    <?= ui_acao_post('excluir', (int)$eq['id'], ui_icon('trash', 'ic--sm'), 'icon-btn icon-btn--sm icon-btn--danger', [
                        'title' => 'Excluir enquete', 'aria-label' => 'Excluir enquete',
                        'data-confirm' => 'A enquete e todos os seus votos serão apagados permanentemente.',
                        'data-confirm-title' => 'Excluir enquete?', 'data-confirm-ok' => 'Excluir',
                    ]) ?>
                  </span>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Painel Lateral de Resultados e Visualização -->
    <div class="card">
      <div class="card__head">
        <div>
          <div class="card__title">Resultados em Tempo Real</div>
          <div class="card__sub"><?= e($enquete_destaque['votos'] ?? '0') ?> votos apurados</div>
        </div>
        <div style="display:flex;gap:4px">
          <?= ($enquete_destaque['status'] ?? '') === 'Ativa' ? ui_badge('Ativa', 'ok') : ui_badge('Encerrada') ?>
          <?php if (!empty($enquete_destaque['destaque_sidebar'])): ?>
            <?= ui_badge('Na Capa', 'brand') ?>
          <?php endif; ?>
        </div>
      </div>
      <div class="card__body">
        <span class="badge badge--neutral badge--sm" style="margin-bottom:8px"><?= e($enquete_destaque['categoria_tag'] ?? 'Geral') ?></span>
        <h4 style="font-size:17px;line-height:1.35;font-weight:600;margin-bottom:8px"><?= e($enquete_destaque['pergunta'] ?? '') ?></h4>
        <?php if (!empty($enquete_destaque['descricao'])): ?>
          <p class="muted text-sm" style="margin-bottom:18px"><?= e($enquete_destaque['descricao']) ?></p>
        <?php endif; ?>

        <?php if (empty($resultados_opcoes)): ?>
          <p class="muted text-sm">Esta enquete ainda não tem opções de resposta.</p>
        <?php else: ?>
          <div class="stack stack--sm">
            <?php foreach ($resultados_opcoes as $res): ?>
              <div>
                <div class="row row--between text-sm" style="margin-bottom:6px">
                  <span style="font-weight:500"><?= e($res['opcao']) ?></span>
                  <span class="strong"><?= (int)$res['percentual'] ?>% <span class="faint" style="font-weight:400">(<?= (int)$res['votos'] ?>)</span></span>
                </div>
                <div class="poll-bar">
                  <i style="width: <?= (int)$res['percentual'] ?>%; background: <?= e($res['cor']) ?>"></i>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <div class="card__foot" style="font-size:12px;color:var(--text-muted)">
        <span>Regra: <?= !empty($enquete_destaque['permitir_multipla']) ? 'Múltipla escolha (até ' . $enquete_destaque['max_escolhas'] . ' opções)' : 'Voto único' ?></span>
        <span>Prazo: <?= e($enquete_destaque['data'] ?? '') ?></span>
      </div>
    </div>

  </div>
<?php endif; ?>

<!-- Modal Avançado: Nova Enquete com Construtor de Opções e Configurações -->
<div id="modal-nova-enquete" class="modal" role="dialog" aria-modal="true" aria-labelledby="titulo-nova-enquete">
  <form method="POST" action="" class="modal__panel" style="max-width:680px">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <div class="modal__head">
      <h3 class="modal__title" id="titulo-nova-enquete">Criar Nova Enquete Escolar</h3>
      <button type="button" class="icon-btn icon-btn--sm" data-modal-close aria-label="Fechar"><?= ui_icon('x') ?></button>
    </div>
    
    <div class="modal__body stack stack--md" style="max-height:75vh;overflow-y:auto">
      
      <!-- 1. Pergunta e Descrição -->
      <div class="field">
        <div class="label-ai-row">
          <label class="label" for="enq-pergunta">Pergunta da Enquete *</label>
          <button type="button" class="ai-chip-btn" onclick="abrirAssistenteIA('enquete_pergunta','enq-pergunta','Pergunta da enquete',document.getElementById('enq-pergunta').value)">Sugerir pergunta</button>
        </div>
        <input type="text" id="enq-pergunta" name="pergunta" required placeholder="Ex: Qual tema você prefere para a Semana da Ciência e Inovação?" class="input" style="font-size:14px;font-weight:600">
      </div>

      <div class="field">
        <div class="label-ai-row">
          <label class="label" for="enq-descricao">Contexto ou Descrição Breve <small>(Opcional)</small></label>
          <button type="button" class="ai-chip-btn" onclick="abrirAssistenteIA('enquete_descricao','enq-descricao','Descrição da enquete',document.getElementById('enq-descricao').value)">Melhorar descrição</button>
        </div>
        <textarea id="enq-descricao" name="descricao" rows="2" placeholder="Explique brevemente para os estudantes o propósito da votação..." class="textarea"></textarea>
      </div>

      <!-- 2. Categoria / Tag Temática -->
      <div class="row row--wrap" style="gap:12px">
        <div class="field" style="flex:1;min-width:200px">
          <label class="label" for="enq-cat-tag">Categoria Temática</label>
          <select id="enq-cat-tag" name="categoria_tag" class="select">
            <option value="Geral">Geral / Opinião</option>
            <option value="Cultura &amp; Eventos">Cultura &amp; Eventos</option>
            <option value="Estrutura Escolar">Estrutura Escolar &amp; Espaços</option>
            <option value="Refeitório &amp; Cardápio">Refeitório &amp; Alimentação</option>
            <option value="Jogos &amp; Esportes">Jogos &amp; Esportes Interclasses</option>
            <option value="Biblioteca &amp; Leituras">Biblioteca &amp; Leituras</option>
          </select>
        </div>

        <div class="field" style="flex:1;min-width:180px">
          <label class="label" for="enq-data">Data de Encerramento</label>
          <input type="date" id="enq-data" name="data_encerramento" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" class="input">
        </div>
      </div>

      <!-- 3. Construtor Dinâmico de Opções de Resposta -->
      <div class="card" style="padding:14px;background:var(--surface-2);border:1px solid var(--line)">
        <div class="row row--between" style="margin-bottom:10px">
          <label class="label" style="margin-bottom:0">Opções de Resposta * <small>(Personalize texto e cores)</small></label>
          <button type="button" class="btn btn--sm" onclick="adicionarOpcaoEnquete()"><?= ui_icon('plus', 'ic--sm') ?> Adicionar Opção</button>
        </div>

        <div id="container-opcoes-dinamicas" class="stack stack--sm">
          <!-- Opções iniciais padrão -->
          <div class="opcao-linha row" style="gap:8px;align-items:center">
            <span class="faint text-sm" style="width:20px;text-align:center">1</span>
            <input type="text" name="opcoes_texto[]" required placeholder="Primeira opção de resposta" class="input" style="flex:1">
            <input type="color" name="opcoes_cor[]" value="#0f5368" title="Cor da barra de progresso" style="width:36px;height:36px;padding:2px;border:1px solid var(--line);border-radius:var(--r-sm);cursor:pointer">
            <button type="button" class="icon-btn icon-btn--sm icon-btn--danger" onclick="removerOpcaoEnquete(this)" title="Remover"><?= ui_icon('trash', 'ic--sm') ?></button>
          </div>

          <div class="opcao-linha row" style="gap:8px;align-items:center">
            <span class="faint text-sm" style="width:20px;text-align:center">2</span>
            <input type="text" name="opcoes_texto[]" required placeholder="Segunda opção de resposta" class="input" style="flex:1">
            <input type="color" name="opcoes_cor[]" value="#a51f2a" title="Cor da barra de progresso" style="width:36px;height:36px;padding:2px;border:1px solid var(--line);border-radius:var(--r-sm);cursor:pointer">
            <button type="button" class="icon-btn icon-btn--sm icon-btn--danger" onclick="removerOpcaoEnquete(this)" title="Remover"><?= ui_icon('trash', 'ic--sm') ?></button>
          </div>

          <div class="opcao-linha row" style="gap:8px;align-items:center">
            <span class="faint text-sm" style="width:20px;text-align:center">3</span>
            <input type="text" name="opcoes_texto[]" placeholder="Terceira opção (opcional)" class="input" style="flex:1">
            <input type="color" name="opcoes_cor[]" value="#15803d" title="Cor da barra de progresso" style="width:36px;height:36px;padding:2px;border:1px solid var(--line);border-radius:var(--r-sm);cursor:pointer">
            <button type="button" class="icon-btn icon-btn--sm icon-btn--danger" onclick="removerOpcaoEnquete(this)" title="Remover"><?= ui_icon('trash', 'ic--sm') ?></button>
          </div>
        </div>

        <details style="margin-top:10px">
          <summary class="link text-sm" style="cursor:pointer">Ou cole várias opções de uma vez (uma por linha)</summary>
          <div style="margin-top:8px">
            <textarea name="opcoes_rapidas" rows="3" placeholder="Opção 1&#10;Opção 2&#10;Opção 3" class="textarea"></textarea>
          </div>
        </details>
      </div>

      <!-- 4. Regras e Modos de Votação -->
      <div class="card" style="padding:14px;border:1px solid var(--line)">
        <div class="strong text-sm" style="margin-bottom:10px">Regras de Participação e Privacidade</div>
        
        <div class="stack stack--sm">
          <label class="row" style="gap:8px;cursor:pointer">
            <input type="checkbox" name="permitir_multipla" id="check-multipla" value="1" onchange="toggleMultiplaConfig()">
            <span>Permitir <strong>Múltipla Escolha</strong> (aluno pode marcar mais de uma resposta)</span>
          </label>

          <div id="wrap-max-escolhas" style="display:none;margin-left:24px" class="field">
            <label class="label" for="enq-max-escolhas">Máximo de escolhas permitidas por participante:</label>
            <input type="number" id="enq-max-escolhas" name="max_escolhas" value="2" min="2" max="10" class="input" style="width:100px">
          </div>

          <div class="field" style="margin-top:6px">
            <label class="label" for="enq-exibir-quando">Exibição dos Resultados Parciais:</label>
            <select id="enq-exibir-quando" name="exibir_resultados_apos" class="select">
              <option value="apos_votar" selected>Imediatamente após o voto do participante</option>
              <option value="sempre">Sempre visíveis antes e depois de votar</option>
              <option value="apos_encerrar">Apenas quando a enquete estiver encerrada (voto secreto)</option>
            </select>
          </div>

          <label class="row" style="gap:8px;cursor:pointer;margin-top:6px">
            <input type="checkbox" name="destaque_sidebar" value="1" checked>
            <span>Definir como <strong>Destaque Principal na Capa</strong> (Voz do Aluno)</span>
          </label>
        </div>
      </div>

    </div>

    <div class="modal__foot">
      <button type="button" class="btn" data-modal-close>Cancelar</button>
      <button type="submit" name="criar_enquete" value="1" class="btn btn--primary">Publicar Enquete</button>
    </div>
  </form>
</div>

<script>
function toggleMultiplaConfig() {
  var ck = document.getElementById('check-multipla');
  var wrap = document.getElementById('wrap-max-escolhas');
  if (ck && wrap) {
    wrap.style.display = ck.checked ? 'block' : 'none';
  }
}

function atualizarNumeracaoOpcoes() {
  var linhas = document.querySelectorAll('#container-opcoes-dinamicas .opcao-linha');
  linhas.forEach(function(l, idx){
    var span = l.querySelector('span');
    if (span) span.textContent = (idx + 1);
  });
}

function adicionarOpcaoEnquete() {
  var container = document.getElementById('container-opcoes-dinamicas');
  if (!container) return;
  var count = container.querySelectorAll('.opcao-linha').length + 1;
  var palette = ['#0f5368', '#a51f2a', '#15803d', '#ca8a04', '#475569', '#7c3aed', '#0284c7'];
  var cor = palette[(count - 1) % palette.length];

  var div = document.createElement('div');
  div.className = 'opcao-linha row';
  div.style.cssText = 'gap:8px;align-items:center';
  div.innerHTML = '<span class="faint text-sm" style="width:20px;text-align:center">' + count + '</span>' +
                  '<input type="text" name="opcoes_texto[]" required placeholder="Nova opção de resposta" class="input" style="flex:1">' +
                  '<input type="color" name="opcoes_cor[]" value="' + cor + '" title="Cor da barra de progresso" style="width:36px;height:36px;padding:2px;border:1px solid var(--line);border-radius:var(--r-sm);cursor:pointer">' +
                  '<button type="button" class="icon-btn icon-btn--sm icon-btn--danger" onclick="removerOpcaoEnquete(this)" title="Remover"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>';
  container.appendChild(div);
  atualizarNumeracaoOpcoes();
}

function removerOpcaoEnquete(btn) {
  var container = document.getElementById('container-opcoes-dinamicas');
  if (container.querySelectorAll('.opcao-linha').length <= 2) {
    alert('A enquete precisa de no mínimo duas opções de resposta.');
    return;
  }
  btn.closest('.opcao-linha').remove();
  atualizarNumeracaoOpcoes();
}
</script>

<!-- ============================================================ -->
<!-- MODAL: NOVA ENQUETE (GERAÇÃO EDITORIAL)                      -->
<!-- ============================================================ -->
<div id="modal-gerar-enquete" class="modal" role="dialog" aria-modal="true" aria-labelledby="mge-titulo">
  <div class="modal__panel ed-modal__panel">

    <!-- Cabeçalho -->
    <div class="ed-modal__head">
      <div>
        <h3 class="ed-modal__title" id="mge-titulo">Nova enquete</h3>
        <p class="ed-modal__subtitle">Crie uma pergunta imparcial e opções de resposta prontas para votação.</p>
      </div>
      <button type="button" class="icon-btn icon-btn--sm ed-modal__close" data-modal-close aria-label="Fechar">
        <?= ui_icon('x') ?>
      </button>
    </div>

    <!-- Corpo com scroll -->
    <div class="ed-modal__scroll">

      <!-- Configuração -->
      <div id="mge-config-painel" class="ed-modal__body">
        <div class="ed-modal__stack">

          <div>
            <label class="ed-modal__label" for="mge-assunto">Tema ou assunto da enquete<span class="ed-modal__req" aria-hidden="true">*</span></label>
            <textarea id="mge-assunto" class="ed-modal__textarea" rows="2"
              placeholder="Sobre o que você quer ouvir os estudantes? Ex: tema da Semana Cultural ou melhorias no recreio…"></textarea>
          </div>

          <div>
            <label class="ed-modal__label" for="mge-info">Informações adicionais <span style="font-weight:400;color:#64748b">(opcional)</span></label>
            <textarea id="mge-info" class="ed-modal__textarea" rows="2"
              placeholder="Critérios, áreas que devem aparecer nas opções ou restrições…"></textarea>
          </div>

          <div class="ed-modal__grid">
            <div>
              <label class="ed-modal__grid-label" for="mge-categoria">Categoria</label>
              <select id="mge-categoria" class="ed-modal__select">
                <option value="Geral">Geral / Opinião</option>
                <option value="Cultura &amp; Eventos">Cultura &amp; Eventos</option>
                <option value="Estrutura Escolar">Estrutura Escolar &amp; Espaços</option>
                <option value="Refeitório &amp; Cardápio">Refeitório &amp; Alimentação</option>
                <option value="Jogos &amp; Esportes">Jogos &amp; Esportes Interclasses</option>
                <option value="Biblioteca &amp; Leituras">Biblioteca &amp; Leituras</option>
              </select>
            </div>

            <div>
              <label class="ed-modal__grid-label" for="mge-qtd">Quantidade de opções</label>
              <select id="mge-qtd" class="ed-modal__select">
                <option value="3">3 opções</option>
                <option value="4" selected>4 opções</option>
                <option value="5">5 opções</option>
                <option value="6">6 opções</option>
              </select>
            </div>

            <div style="grid-column:1/-1">
              <label class="ed-modal__grid-label" for="mge-estilo">Estilo editorial</label>
              <select id="mge-estilo" class="ed-modal__select">
                <option value="popular" selected>Popular e acessível (ideal para estudantes)</option>
                <option value="jornalistico">Jornalístico e profissional</option>
                <option value="criativo">Criativo e impactante</option>
                <option value="informativo">Informativo e objetivo</option>
                <option value="formal">Formal e institucional</option>
              </select>
            </div>
          </div>

          <div class="ed-modal__note">
            <?= ui_icon('info', 'ic--sm') ?>
            <span>Revise a pergunta e as opções antes de publicar a enquete no portal.</span>
          </div>

        </div>

        <div class="ed-modal__foot">
          <button type="button" class="btn" data-modal-close>Cancelar</button>
          <button type="button" class="ed-btn-primary" onclick="gerarEnqueteCompleta()">
            <?= ui_icon('chart', 'ic--sm') ?>
            <span>Gerar enquete</span>
          </button>
        </div>
      </div>

      <!-- Carregando -->
      <div id="mge-loading" class="ed-modal__state" style="display:none">
        <div class="ed-modal__spinner" aria-hidden="true"></div>
        <div style="font-size:15px;font-weight:600;color:#0f172a;margin-bottom:6px">Elaborando enquete<span class="ai-loading__dots"></span></div>
        <div style="font-size:13px;color:#64748b">Estruturando pergunta imparcial, contexto breve e opções equilibradas.</div>
      </div>

      <!-- Resultado -->
      <div id="mge-resultado" class="ed-modal__body" style="display:none">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:14px">
          <div style="display:flex;align-items:center;gap:8px;color:#0f172a">
            <span style="color:#15803d;display:inline-flex"><?= ui_icon('check-c', 'ic--sm') ?></span>
            <strong style="font-size:14.5px">Enquete pronta para revisão</strong>
          </div>
          <span style="font-size:12px;color:#64748b">Defina prazo e regras ao aplicar</span>
        </div>

        <div class="ed-preview">
          <div class="ed-preview__row ed-preview__row--muted">
            <span id="mge-preview-cat" class="badge badge--brand badge--sm"></span>
          </div>
          <div class="ed-preview__row">
            <div class="ed-preview__meta">Pergunta</div>
            <div id="mge-preview-pergunta" style="font-size:16px;font-weight:700;color:#0f172a;line-height:1.4"></div>
          </div>
          <div class="ed-preview__row">
            <div class="ed-preview__meta">Contexto breve</div>
            <div id="mge-preview-desc" class="ed-preview__subtitulo"></div>
          </div>
          <div class="ed-preview__row">
            <div class="ed-preview__meta" style="margin-bottom:8px">Opções de resposta</div>
            <div id="mge-preview-opcoes" class="stack stack--sm"></div>
          </div>
        </div>

        <div class="ed-modal__foot ed-modal__foot--between">
          <button type="button" class="btn btn--sm" onclick="gerarEnqueteCompleta()">
            <?= ui_icon('restore', 'ic--sm') ?> Gerar novamente
          </button>
          <div class="ed-modal__foot-actions">
            <button type="button" class="btn" onclick="mge_mostrar('config')">Ajustar tema</button>
            <button type="button" class="ed-btn-primary" onclick="mge_aplicarNoFormulario()">
              <?= ui_icon('check', 'ic--sm') ?>
              <span>Usar no formulário</span>
            </button>
          </div>
        </div>
      </div>

      <!-- Erro -->
      <div id="mge-erro" class="ed-modal__state" style="display:none">
        <div style="color:#b91c1c;margin-bottom:10px"><?= ui_icon('alert', 'ic--lg') ?></div>
        <div style="font-size:15px;font-weight:700;color:#b91c1c;margin-bottom:6px">Não foi possível gerar a enquete</div>
        <div id="mge-erro-msg" style="font-size:13px;color:#64748b;margin-bottom:18px;line-height:1.55;max-width:400px;margin-inline:auto"></div>
        <button type="button" class="btn" onclick="mge_mostrar('config')">Voltar e tentar novamente</button>
      </div>

    </div>
  </div>
</div>

<script>
(function () {
  var enqueteGerada = null;

  window.abrirModalGerarEnquete = function () {
    mge_mostrar('config');
    if (window.farolModal) window.farolModal.open('modal-gerar-enquete');
    setTimeout(function () {
      var el = document.getElementById('mge-assunto');
      if (el) el.focus();
    }, 60);
  };

  window.mge_mostrar = function (estado) {
    ['mge-config-painel', 'mge-loading', 'mge-resultado', 'mge-erro'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.style.display = 'none';
    });
    var alvo = {
      config: 'mge-config-painel',
      loading: 'mge-loading',
      resultado: 'mge-resultado',
      erro: 'mge-erro'
    }[estado];
    var a = document.getElementById(alvo);
    if (a) a.style.display = '';
  };

  window.gerarEnqueteCompleta = function () {
    var assunto = (document.getElementById('mge-assunto') || {}).value || '';
    var info    = (document.getElementById('mge-info') || {}).value || '';
    var cat     = (document.getElementById('mge-categoria') || {}).value || 'Geral';
    var qtd     = parseInt((document.getElementById('mge-qtd') || {}).value || '4', 10);
    var estilo  = (document.getElementById('mge-estilo') || {}).value || 'popular';

    if (!assunto.trim()) {
      var el = document.getElementById('mge-assunto');
      if (el) { el.focus(); el.style.border = '2px solid #ef4444'; setTimeout(function () { el.style.border = ''; }, 2500); }
      if (window.farolToast) window.farolToast('⚠️ Informe o tema ou assunto da enquete.');
      return;
    }

    mge_mostrar('loading');

    fetch((window.FAROL_BASE_URL || '') + '/admin/api-ai-assistant.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        csrf_token: window.FAROL_CSRF || '',
        tipo_conteudo: 'enquete_completa',
        modo: 'gerar',
        estilo: estilo,
        assunto: assunto.trim(),
        informacoes: info.trim(),
        categoria_tag: cat,
        qtd_opcoes: qtd,
        nome_jornal: 'O Farol',
        publico_alvo: 'estudantes e comunidade escolar'
      })
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (data.erro) {
        mge_erro(data.erro + (data.ajuda ? ' ' + data.ajuda : ''));
        return;
      }
      var s = data.sugestoes && data.sugestoes[0];
      if (!s || !s.dados || !s.dados.pergunta) {
        mge_erro('A IA não retornou uma estrutura de enquete válida. Tente novamente.');
        return;
      }
      enqueteGerada = s.dados;
      mge_renderPreview(enqueteGerada);
      mge_mostrar('resultado');
    })
    .catch(function () {
      mge_erro('Erro de conexão. Verifique sua internet e tente novamente.');
    });
  };

  function mge_erro(msg) {
    var el = document.getElementById('mge-erro-msg');
    if (el) el.textContent = msg;
    mge_mostrar('erro');
  }

  function mge_renderPreview(d) {
    var catEl = document.getElementById('mge-preview-cat');
    var pergEl = document.getElementById('mge-preview-pergunta');
    var descEl = document.getElementById('mge-preview-desc');
    var opEl = document.getElementById('mge-preview-opcoes');

    if (catEl) catEl.textContent = d.categoria_tag || 'Geral';
    if (pergEl) pergEl.textContent = d.pergunta || '';
    if (descEl) descEl.textContent = d.descricao || '—';

    if (opEl) {
      var palette = ['#0f5368', '#a51f2a', '#15803d', '#ca8a04', '#475569', '#7c3aed'];
      opEl.innerHTML = (d.opcoes || []).map(function (op, idx) {
        var cor = palette[idx % palette.length];
        return '<div style="display:flex;align-items:center;gap:10px;padding:8px 12px;background:var(--surface-2,#f9fafb);border:1px solid var(--line,#e5e7eb);border-radius:var(--r-sm,6px)">' +
               '<span style="width:10px;height:10px;border-radius:50%;background:' + cor + ';flex-shrink:0"></span>' +
               '<span style="font-size:13.5px;font-weight:500;color:#111">' + esc(op) + '</span>' +
               '</div>';
      }).join('');
    }
  }

  window.mge_aplicarNoFormulario = function () {
    if (!enqueteGerada) return;
    var d = enqueteGerada;

    var inpPerg = document.getElementById('enq-pergunta');
    var inpDesc = document.getElementById('enq-descricao');
    var selCat  = document.getElementById('enq-cat-tag');
    var container = document.getElementById('container-opcoes-dinamicas');

    if (inpPerg) inpPerg.value = d.pergunta || '';
    if (inpDesc) inpDesc.value = d.descricao || '';
    if (selCat && d.categoria_tag) {
      for (var i = 0; i < selCat.options.length; i++) {
        if (selCat.options[i].value === d.categoria_tag) {
          selCat.selectedIndex = i;
          break;
        }
      }
    }

    if (container && Array.isArray(d.opcoes) && d.opcoes.length >= 2) {
      var palette = ['#0f5368', '#a51f2a', '#15803d', '#ca8a04', '#475569', '#7c3aed', '#0284c7'];
      container.innerHTML = '';
      d.opcoes.forEach(function (op, idx) {
        var cor = palette[idx % palette.length];
        var div = document.createElement('div');
        div.className = 'opcao-linha row';
        div.style.cssText = 'gap:8px;align-items:center';
        div.innerHTML = '<span class="faint text-sm" style="width:20px;text-align:center">' + (idx + 1) + '</span>' +
                        '<input type="text" name="opcoes_texto[]" required value="' + escAttr(op) + '" class="input" style="flex:1">' +
                        '<input type="color" name="opcoes_cor[]" value="' + cor + '" title="Cor da barra de progresso" style="width:36px;height:36px;padding:2px;border:1px solid var(--line);border-radius:var(--r-sm);cursor:pointer">' +
                        '<button type="button" class="icon-btn icon-btn--sm icon-btn--danger" onclick="removerOpcaoEnquete(this)" title="Remover"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>';
        container.appendChild(div);
      });
    }

    if (window.farolModal) {
      window.farolModal.close('modal-gerar-enquete');
      setTimeout(function () {
        window.farolModal.open('modal-nova-enquete');
      }, 60);
    }
    if (window.farolToast) window.farolToast('✨ Enquete preenchida no formulário! Revise e publique quando estiver pronta.');
  };

  function esc(s) {
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }
  function escAttr(s) {
    return esc(s).replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  }
})();
</script>

<?= ui_form_acao_post() ?>
<div class="modal" id="modal-reabrir-enquete" role="dialog" aria-modal="true" aria-labelledby="modal-reabrir-tit">
  <div class="modal__panel" style="max-width:480px">
    <div class="modal__head">
      <h3 class="modal__title" id="modal-reabrir-tit">Reabrir e corrigir enquete</h3>
      <button type="button" class="btn btn--sm" data-modal-close>×</button>
    </div>
    <form method="POST" action="">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="reabrir_id" id="reabrir-id" value="">
      <div class="modal__body" style="display:grid;gap:12px">
        <div class="field">
          <label class="label" for="reabrir-pergunta">Pergunta da enquete</label>
          <input type="text" class="input" name="reabrir_pergunta" id="reabrir-pergunta" required>
        </div>
        <div class="field">
          <label class="label" for="reabrir-categoria">Categoria / Tag</label>
          <input type="text" class="input" name="reabrir_categoria" id="reabrir-categoria" placeholder="Geral">
        </div>
        <div class="field">
          <label class="label" for="reabrir-data-fim">Novo prazo de encerramento (deixe vazio para sem prazo)</label>
          <input type="date" class="input" name="reabrir_data_fim" id="reabrir-data-fim">
        </div>
        <label class="row" style="gap:8px;cursor:pointer">
          <input type="checkbox" name="reabrir_destaque" id="reabrir-destaque" value="1">
          <span class="text-sm">Exibir como enquete em destaque na capa</span>
        </label>
      </div>
      <div class="modal__foot">
        <button type="button" class="btn" data-modal-close>Cancelar</button>
        <button type="submit" name="reabrir_enquete" value="1" class="btn btn--primary">Salvar e reabrir</button>
      </div>
    </form>
  </div>
</div>
<script>
function abrirModalReabrirEnquete(id, pergunta, cat, dataFim, destaque) {
  document.getElementById('reabrir-id').value = id;
  document.getElementById('reabrir-pergunta').value = pergunta || '';
  document.getElementById('reabrir-categoria').value = cat || 'Geral';
  document.getElementById('reabrir-data-fim').value = dataFim ? String(dataFim).slice(0, 10) : '';
  document.getElementById('reabrir-destaque').checked = Number(destaque) === 1;
  if (window.farolModal) window.farolModal.open('modal-reabrir-enquete');
  else document.getElementById('modal-reabrir-enquete').classList.add('is-open');
}
</script>
<?php require_once __DIR__ . '/footer.php'; ?>