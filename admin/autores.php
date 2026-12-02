<?php
/**
 * O FAROL - Autores e Equipe Editorial
 * Diretório tipográfico (sem exigência de foto) com função, turma, biografia, status e reportagens.
 */
declare(strict_types=1);
$admin_title = "Autores e equipe";
$admin_breadcrumb = "Autores e equipe editorial";
require_once __DIR__ . '/header.php';

$pdo = getDBConnection();
$mensagem = '';
$erro = '';
farol_flash_ler($mensagem, $erro);
$erro_carga = '';

// Processar cadastro de novo autor via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cadastrar_autor'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = "Sessão inválida ou expirada. Tente novamente.";
    } else {
        $nome = trim($_POST['nome'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $cargo = trim($_POST['cargo'] ?? 'Repórter');
        $turma = trim($_POST['turma'] ?? '');
        $bio = trim($_POST['bio'] ?? '');
        $foto = '';

        if (empty($nome)) {
            $erro = "O nome do autor é obrigatório.";
        } elseif ($pdo) {
            try {
                $stmt = $pdo->prepare("INSERT INTO autores (nome, email, cargo, turma, biografia, foto, ativo, criado_em) VALUES (?, ?, ?, ?, ?, ?, 1, NOW())");
                $stmt->execute([$nome, $email, $cargo, $turma, $bio, $foto]);
                $novoId = (int)$pdo->lastInsertId();
                log_audit('criar_autor', 'autores', $novoId, "Autor '{$nome}' cadastrado");
                $mensagem = "Autor '{$nome}' cadastrado com sucesso!";
            } catch (Exception $e) {
                $erro = farol_erro_seguro($e, "Erro ao cadastrar autor.");
            }
        } else {
            $erro = "Banco de dados temporariamente inacessível.";
        }
    }
}

// Alternar status ativo/inativo
$ap = farol_acao_post();
if ($ap && $ap['acao'] === 'alternar' && $pdo) {
    if (!$ap['csrf_ok']) {
        $erro = "Sessão inválida ou expirada. Tente novamente.";
    } else {
        try {
            $idToggle = $ap['id'];
            $stmt = $pdo->prepare("UPDATE autores SET ativo = NOT ativo WHERE id = ?");
            $stmt->execute([$idToggle]);
            log_audit('toggle_autor', 'autores', $idToggle, "Status do autor #{$idToggle} alternado");
            farol_flash('ok', "Status do membro atualizado com sucesso!");
            farol_redirecionar_mesma_pagina();
        } catch (Exception $e) {
            $erro = "Não foi possível atualizar o status do autor.";
        }
    }
}

// Filtros
$funcao_filtro = $_GET['funcao'] ?? '';
$status_filtro = $_GET['status'] ?? '';
$busca = trim($_GET['q'] ?? '');

// Consulta autores do banco
$autores_cards = [];
$total_ativos = 0;
$total_reportagens_assinadas = 0;

if ($pdo) {
    try {
        $sql = "SELECT a.*, COUNT(na.noticia_id) as qtd_noticias
                FROM autores a
                LEFT JOIN noticia_autores na ON a.id = na.autor_id
                WHERE 1=1";
        $params = [];
        if (!empty($busca)) {
            $sql .= " AND (a.nome LIKE ? OR a.cargo LIKE ? OR a.turma LIKE ?)";
            $params[] = "%{$busca}%";
            $params[] = "%{$busca}%";
            $params[] = "%{$busca}%";
        }
        if (!empty($funcao_filtro)) {
            $sql .= " AND a.cargo LIKE ?";
            $params[] = "%{$funcao_filtro}%";
        }
        if ($status_filtro === 'ativos') {
            $sql .= " AND a.ativo = 1";
        } elseif ($status_filtro === 'inativos') {
            $sql .= " AND a.ativo = 0";
        }
        $sql .= " GROUP BY a.id ORDER BY a.ativo DESC, qtd_noticias DESC, a.nome ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $bdAutores = $stmt->fetchAll();

        foreach ($bdAutores as $aut) {
            $cargo_formatado = (string)($aut['cargo'] ?? '');
            if (!empty($aut['turma'])) {
                $cargo_formatado .= ($cargo_formatado !== '' ? ' · ' : '') . $aut['turma'];
            }
            $qtdN = (int)($aut['qtd_noticias'] ?? 0);
            $isAtivo = !empty($aut['ativo']);
            if ($isAtivo) $total_ativos++;
            $total_reportagens_assinadas += $qtdN;

            $autores_cards[] = [
                'id' => (int)$aut['id'],
                'nome' => $aut['nome'],
                'cargo' => $cargo_formatado !== '' ? $cargo_formatado : 'Colaborador',
                'bio' => trim((string)($aut['biografia'] ?? '')),
                'qtd_num' => $qtdN,
                'qtd' => $qtdN . ($qtdN === 1 ? ' reportagem' : ' reportagens'),
                'ativo' => $isAtivo
            ];
        }
    } catch (Exception $e) {
        $erro_carga = farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }
}
?>

<?= ui_page_header('Autores e equipe editorial', 'Gerencie estudantes, orientadores e colaboradores que assinam as reportagens.',
    '<button type="button" class="btn btn--primary" data-modal-open="modal-novo-autor">' . ui_icon('user-plus') . ' Cadastrar autor</button>') ?>

<?= ui_alerts($mensagem, $erro) ?>
<?php if ($erro_carga !== ''): ?><?= ui_load_error($erro_carga) ?><?php endif; ?>

<!-- Resumo rápido -->
<div class="kpi-strip kpi-strip--3">
  <div class="kpi-cell">
    <div class="kpi-cell__top"><span>Membros exibidos</span><?= ui_icon('users') ?></div>
    <div class="kpi-cell__val"><?= count($autores_cards) ?></div>
    <div class="kpi-cell__meta">Na equipe editorial</div>
  </div>
  <div class="kpi-cell">
    <div class="kpi-cell__top"><span>Ativos</span><?= ui_icon('check-c') ?></div>
    <div class="kpi-cell__val"><?= $total_ativos ?></div>
    <div class="kpi-cell__meta">Disponíveis para assinatura</div>
  </div>
  <div class="kpi-cell">
    <div class="kpi-cell__top"><span>Assinaturas em matérias</span><?= ui_icon('pen') ?></div>
    <div class="kpi-cell__val"><?= $total_reportagens_assinadas ?></div>
    <div class="kpi-cell__meta">Reportagens atribuídas</div>
  </div>
</div>

<!-- Filtros -->
<form method="GET" action="" class="card toolbar">
  <div class="input-icon">
    <?= ui_icon('search') ?>
    <input type="search" name="q" value="<?= e($busca) ?>" placeholder="Buscar por nome, função ou turma…" class="input" aria-label="Buscar autor">
  </div>
  <div class="toolbar__group">
    <select name="funcao" onchange="this.form.submit()" class="select" aria-label="Filtrar por função">
      <option value="">Todas as funções</option>
      <?php foreach (['Repórter' => 'Repórter', 'Editor' => 'Editor', 'Colunista' => 'Colunista', 'Fotógrafo' => 'Fotógrafo', 'orientador' => 'Professor orientador'] as $v => $l): ?>
        <option value="<?= e($v) ?>" <?= $funcao_filtro === $v ? 'selected' : '' ?>><?= e($l) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="status" onchange="this.form.submit()" class="select" aria-label="Filtrar por status">
      <option value="">Todos os status</option>
      <option value="ativos" <?= $status_filtro === 'ativos' ? 'selected' : '' ?>>Ativos</option>
      <option value="inativos" <?= $status_filtro === 'inativos' ? 'selected' : '' ?>>Inativos</option>
    </select>
    <?php if ($busca !== '' || $funcao_filtro !== '' || $status_filtro !== ''): ?><a href="<?= BASE_URL ?>/admin/autores.php" class="btn btn--ghost">Limpar</a><?php endif; ?>
  </div>
</form>

<?php if (empty($autores_cards)): ?>
  <div class="card">
    <?php if ($busca !== '' || $funcao_filtro !== '' || $status_filtro !== ''): ?>
      <?= ui_empty('search', 'Nenhum autor encontrado', 'Nenhum resultado para os filtros aplicados.') ?>
    <?php else: ?>
      <?= ui_empty('users', 'Nenhum autor cadastrado', 'Cadastre os estudantes e orientadores que assinam as reportagens.',
          '<button type="button" class="btn btn--primary" data-modal-open="modal-novo-autor">' . ui_icon('user-plus') . ' Cadastrar autor</button>') ?>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="cols cols--3">
    <?php foreach ($autores_cards as $membro): ?>
      <div class="member-card">
        <div class="member-card__head">
          <div class="member-card__avatar" aria-hidden="true">
            <?= e(ui_initials($membro['nome'])) ?>
          </div>
          <div class="grow" style="min-width:0">
            <div class="member-card__name truncate-1"><?= e($membro['nome']) ?></div>
            <div class="member-card__role truncate-1"><?= e($membro['cargo']) ?></div>
          </div>
          <?= $membro['ativo'] ? ui_badge('Ativo', 'ok') : ui_badge('Inativo') ?>
        </div>

        <?php if ($membro['bio'] !== ''): ?>
          <p class="member-card__bio clamp-2"><?= e($membro['bio']) ?></p>
        <?php endif; ?>

        <div class="member-card__foot">
          <span class="strong" style="color:var(--ink-2)"><?= e($membro['qtd']) ?></span>
          <span class="row" style="gap:6px">
            <?= ui_acao_post('alternar', (int)$membro['id'], $membro['ativo'] ? 'Desativar' : 'Ativar', 'btn btn--sm btn--ghost') ?>
            <a href="<?= BASE_URL ?>/admin/noticias.php?autor=<?= urlencode($membro['nome']) ?>" class="btn btn--sm">
              Reportagens &rarr;
            </a>
          </span>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<!-- Modal: novo autor -->
<div id="modal-novo-autor" class="modal" role="dialog" aria-modal="true" aria-labelledby="titulo-novo-autor">
  <form method="POST" action="" class="modal__panel">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <div class="modal__head">
      <h3 class="modal__title" id="titulo-novo-autor">Novo autor / repórter</h3>
      <button type="button" class="icon-btn icon-btn--sm" data-modal-close aria-label="Fechar"><?= ui_icon('x') ?></button>
    </div>
    <div class="modal__body">
      <div class="field">
        <label class="label" for="aut-nome">Nome completo *</label>
        <input type="text" id="aut-nome" name="nome" required placeholder="Ex: Júlia Medeiros" class="input">
      </div>
      <div class="form-grid">
        <div class="field">
          <label class="label" for="aut-cargo">Função / cargo</label>
          <select id="aut-cargo" name="cargo" class="select">
            <option value="Repórter">Repórter</option>
            <option value="Editor de esportes">Editor de esportes</option>
            <option value="Colunista">Colunista</option>
            <option value="Fotógrafo">Fotógrafo</option>
            <option value="Professor orientador">Professor orientador</option>
          </select>
        </div>
        <div class="field">
          <label class="label" for="aut-turma">Turma / série</label>
          <input type="text" id="aut-turma" name="turma" placeholder="Ex: 2º ano B" class="input">
        </div>
      </div>
      <div class="field">
        <label class="label" for="aut-bio">Biografia curta</label>
        <textarea id="aut-bio" name="bio" rows="2" placeholder="Breve apresentação para a equipe editorial..." class="textarea"></textarea>
      </div>
    </div>
    <div class="modal__foot">
      <button type="button" class="btn" data-modal-close>Cancelar</button>
      <button type="submit" name="cadastrar_autor" value="1" class="btn btn--primary">Cadastrar autor</button>
    </div>
  </form>
</div>

<?= ui_form_acao_post() ?>
<?php require_once __DIR__ . '/footer.php'; ?>