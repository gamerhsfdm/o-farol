<?php
/**
 * O FAROL - Central de auditoria
 * Linha do tempo de tudo o que acontece no painel, com filtros, paginação e exportação CSV.
 */
declare(strict_types=1);
$admin_title = "Auditoria";
$admin_breadcrumb = "Auditoria";
require_once __DIR__ . '/header.php';

$pdo = getDBConnection();
$erro_carga = '';

$f_q = trim((string)($_GET['q'] ?? ''));
$f_acao = trim((string)($_GET['acao'] ?? ''));
$f_user = (int)($_GET['usuario'] ?? 0);
$f_ip = trim((string)($_GET['ip'] ?? ''));
$f_de = trim((string)($_GET['de'] ?? ''));
$f_ate = trim((string)($_GET['ate'] ?? ''));
$f_grupo = (string)($_GET['grupo'] ?? '');
$pagina = max(1, (int)($_GET['pagina'] ?? 1));
$por_pagina = 50;

$data_ok = static fn(string $d): bool => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;

// Constrói o WHERE (usado na listagem e na exportação)
$where = ['1=1'];
$params = [];
if ($f_q !== '') {
    $where[] = '(l.detalhes LIKE ? OR l.acao LIKE ?)';
    $params[] = '%' . $f_q . '%';
    $params[] = '%' . $f_q . '%';
}
if ($f_acao !== '') { $where[] = 'l.acao = ?'; $params[] = $f_acao; }
if ($f_user > 0) { $where[] = 'l.usuario_id = ?'; $params[] = $f_user; }
if ($f_ip !== '') { $where[] = 'l.ip = ?'; $params[] = $f_ip; }
if ($f_de !== '' && $data_ok($f_de)) { $where[] = 'l.criado_em >= ?'; $params[] = $f_de . ' 00:00:00'; }
if ($f_ate !== '' && $data_ok($f_ate)) { $where[] = 'l.criado_em <= ?'; $params[] = $f_ate . ' 23:59:59'; }
if ($f_grupo === 'seguranca') {
    $where[] = "l.acao IN ('login_falha','login_bloqueio','checklist_ignorado','alterar_senha','aprovar_cadastro','recusar_cadastro','registro_conta','criar_usuario','editar_usuario','excluir_usuario','status_usuario','atualizar_config','backup_gerado','backup_baixado','backup_excluido')";
}
$where_sql = implode(' AND ', $where);
$base_from = "FROM logs_auditoria l LEFT JOIN usuarios u ON u.id = l.usuario_id WHERE $where_sql";

// Exportação CSV (respeita os filtros atuais)
if ($pdo && ($_GET['export'] ?? '') === 'csv') {
    try {
        $st = $pdo->prepare("SELECT l.criado_em, u.nome AS usuario, u.email, l.acao, l.tabela_afetada, l.registro_id, l.detalhes, l.ip $base_from ORDER BY l.id DESC LIMIT 20000");
        $st->execute($params);
        log_audit('auditoria_exportada', 'logs_auditoria', null, 'Exportação CSV da auditoria');
        while (ob_get_level() > 0) { ob_end_clean(); }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="auditoria-o-farol-' . date('Ymd-His') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Data/hora', 'Usuário', 'E-mail', 'Ação', 'Descrição da ação', 'Tabela', 'Registro', 'Detalhes', 'IP'], ';');
        // Evita injeção de fórmulas ao abrir no Excel/Sheets
        $seguro = static fn($v) => ($v !== null && $v !== '' && strpbrk((string)$v[0], '=+-@') !== false) ? "'" . $v : (string)$v;
        while ($l = $st->fetch()) {
            fputcsv($out, [
                $l['criado_em'], $seguro($l['usuario'] ?? 'Sistema / visitante'), $seguro($l['email'] ?? ''), $l['acao'], farol_rotulo_acao((string)$l['acao']),
                $l['tabela_afetada'], $l['registro_id'], $seguro($l['detalhes'] ?? ''), $l['ip'],
            ], ';');
        }
        fclose($out);
    } catch (Exception $e) {
        error_log('[O Farol] Falha na exportação de auditoria: ' . $e->getMessage());
    }
    exit;
}

$linhas = [];
$total = 0;
$acoes_disponiveis = [];
$usuarios_lista = [];
$resumo = ['eventos24' => 0, 'falhas24' => 0, 'bloqueios24' => 0, 'ignorados30' => 0];
if ($pdo) {
    try {
        $st = $pdo->prepare("SELECT COUNT(*) $base_from");
        $st->execute($params);
        $total = (int)$st->fetchColumn();
        $offset = ($pagina - 1) * $por_pagina;
        $st = $pdo->prepare("SELECT l.*, u.nome AS usuario_nome, u.papel AS usuario_papel $base_from ORDER BY l.id DESC LIMIT $por_pagina OFFSET $offset");
        $st->execute($params);
        $linhas = $st->fetchAll();

        $acoes_disponiveis = $pdo->query("SELECT DISTINCT acao FROM logs_auditoria ORDER BY acao ASC")->fetchAll(PDO::FETCH_COLUMN);
        $usuarios_lista = $pdo->query("SELECT id, nome FROM usuarios ORDER BY nome ASC")->fetchAll();
        $r = $pdo->query("SELECT
              SUM(criado_em >= DATE_SUB(NOW(), INTERVAL 1 DAY)) AS e24,
              SUM(acao = 'login_falha' AND criado_em >= DATE_SUB(NOW(), INTERVAL 1 DAY)) AS f24,
              SUM(acao = 'login_bloqueio' AND criado_em >= DATE_SUB(NOW(), INTERVAL 1 DAY)) AS b24,
              SUM(acao = 'checklist_ignorado' AND criado_em >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS i30
            FROM logs_auditoria")->fetch();
        $resumo = ['eventos24' => (int)($r['e24'] ?? 0), 'falhas24' => (int)($r['f24'] ?? 0), 'bloqueios24' => (int)($r['b24'] ?? 0), 'ignorados30' => (int)($r['i30'] ?? 0)];
    } catch (Exception $e) {
        $erro_carga = farol_erro_seguro($e, 'Falha ao consultar a auditoria.');
    }
}
$total_paginas = max(1, (int)ceil($total / $por_pagina));
$qs_base = array_filter(['q' => $f_q, 'acao' => $f_acao, 'usuario' => $f_user ?: '', 'ip' => $f_ip, 'de' => $f_de, 'ate' => $f_ate, 'grupo' => $f_grupo], static fn($v) => $v !== '' && $v !== null);
$link = static fn(array $extra) => '?' . http_build_query(array_merge($qs_base, $extra));
$filtrando = !empty($qs_base);
?>
<?= ui_page_header('Auditoria', 'Quem fez o quê, quando e de onde. Use os filtros para investigar e exporte em CSV quando precisar.',
    '<a class="btn" href="' . e($link(['export' => 'csv'])) . '">' . ui_icon('download') . ' Exportar CSV</a>') ?>

<?php if ($erro_carga !== ''): ?><?= ui_load_error($erro_carga) ?><?php endif; ?>

<div class="card card--flush" style="margin-bottom:18px">
  <div class="kpi-strip">
    <div class="kpi-cell"><div class="kpi-cell__top"><span>Eventos (24 h)</span><?= ui_icon('history', 'ic--sm') ?></div><div class="kpi-cell__val"><?= number_format($resumo['eventos24'], 0, ',', '.') ?></div><div class="kpi-cell__meta">todas as ações registradas</div></div>
    <div class="kpi-cell"><div class="kpi-cell__top"><span>Falhas de login (24 h)</span><?= ui_icon('lock', 'ic--sm') ?></div><div class="kpi-cell__val"><?= $resumo['falhas24'] ?></div><div class="kpi-cell__meta"><a href="<?= e('?acao=login_falha') ?>">ver detalhes</a></div></div>
    <div class="kpi-cell"><div class="kpi-cell__top"><span>Contas bloqueadas (24 h)</span><?= ui_icon('shield', 'ic--sm') ?></div><div class="kpi-cell__val"><?= $resumo['bloqueios24'] ?></div><div class="kpi-cell__meta">por tentativas inválidas</div></div>
    <div class="kpi-cell"><div class="kpi-cell__top"><span>Checklist ignorado (30 d)</span><?= ui_icon('alert', 'ic--sm') ?></div><div class="kpi-cell__val"><?= $resumo['ignorados30'] ?></div><div class="kpi-cell__meta"><a href="<?= e('?acao=checklist_ignorado') ?>">ver detalhes</a></div></div>
  </div>
</div>

<form method="GET" class="card" style="margin-bottom:18px">
  <div class="card__body">
    <div class="form-grid">
      <div class="field"><label class="label" for="a-q">Buscar nos detalhes</label><input type="search" id="a-q" name="q" value="<?= e($f_q) ?>" class="input" placeholder="Ex.: título da matéria, e-mail…"></div>
      <div class="field">
        <label class="label" for="a-acao">Ação</label>
        <select id="a-acao" name="acao" class="select"><option value="">Todas</option>
          <?php foreach ($acoes_disponiveis as $a): ?><option value="<?= e((string)$a) ?>" <?= $f_acao === $a ? 'selected' : '' ?>><?= e(farol_rotulo_acao((string)$a)) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label class="label" for="a-user">Usuário</label>
        <select id="a-user" name="usuario" class="select"><option value="0">Todos</option>
          <?php foreach ($usuarios_lista as $u): ?><option value="<?= (int)$u['id'] ?>" <?= $f_user === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['nome']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label class="label" for="a-ip">IP</label><input type="text" id="a-ip" name="ip" value="<?= e($f_ip) ?>" class="input mono" placeholder="127.0.0.1"></div>
      <div class="field"><label class="label" for="a-de">De</label><input type="date" id="a-de" name="de" value="<?= e($f_de) ?>" class="input"></div>
      <div class="field"><label class="label" for="a-ate">Até</label><input type="date" id="a-ate" name="ate" value="<?= e($f_ate) ?>" class="input"></div>
    </div>
    <div class="row row--wrap" style="margin-top:12px;gap:8px">
      <button type="submit" class="btn btn--primary"><?= ui_icon('filter', 'ic--sm') ?> Filtrar</button>
      <a class="btn <?= $f_grupo === 'seguranca' ? 'btn--primary' : '' ?>" href="<?= e($f_grupo === 'seguranca' ? '?' : '?grupo=seguranca') ?>"><?= ui_icon('shield', 'ic--sm') ?> Só eventos de segurança</a>
      <?php if ($filtrando): ?><a class="btn btn--ghost" href="?">Limpar filtros</a><?php endif; ?>
    </div>
  </div>
</form>

<div class="card card--flush">
  <div class="card__head"><div><div class="card__title">Registro de atividades</div><div class="card__sub"><?= number_format($total, 0, ',', '.') ?> evento<?= $total === 1 ? '' : 's' ?><?= $filtrando ? ' com os filtros aplicados' : '' ?></div></div></div>
  <?php if (empty($linhas)): ?>
    <?= ui_empty('history', 'Nenhum evento encontrado', $filtrando ? 'Ajuste ou limpe os filtros para ver mais registros.' : 'As ações do painel passam a aparecer aqui.') ?>
  <?php else: ?>
    <div class="tbl-wrap">
      <table class="tbl" style="min-width:860px">
        <thead><tr><th>Quando</th><th>Quem</th><th>Ação</th><th>Detalhes</th><th>IP</th></tr></thead>
        <tbody>
          <?php foreach ($linhas as $l): ?>
            <tr>
              <td class="t-nowrap" title="<?= e(ui_date($l['criado_em'])) ?>"><?= e(ui_date($l['criado_em'])) ?><div class="cell__meta"><?= e(ui_ago($l['criado_em'])) ?></div></td>
              <td>
                <?php if (!empty($l['usuario_nome'])): ?>
                  <div class="cell"><span class="avatar avatar--sm"><?= e(ui_initials($l['usuario_nome'])) ?></span><div><div class="cell__title"><?= e($l['usuario_nome']) ?></div><div class="cell__meta"><?= e(ui_role_label($l['usuario_papel'])) ?></div></div></div>
                <?php else: ?><span class="muted">Sistema / visitante</span><?php endif; ?>
              </td>
              <td><?= ui_badge(farol_rotulo_acao((string)$l['acao']), farol_tom_acao((string)$l['acao'])) ?></td>
              <td style="max-width:420px"><?= e((string)($l['detalhes'] ?? '')) ?><?php if (!empty($l['tabela_afetada'])): ?><div class="cell__meta"><?= e($l['tabela_afetada']) ?><?= $l['registro_id'] ? ' #' . (int)$l['registro_id'] : '' ?></div><?php endif; ?></td>
              <td class="mono t-nowrap"><a href="<?= e($link(['ip' => (string)$l['ip'], 'pagina' => null])) ?>"><?= e((string)$l['ip']) ?></a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($total_paginas > 1): ?>
      <div class="card__foot">
        <span>Página <?= $pagina ?> de <?= $total_paginas ?></span>
        <span class="row" style="gap:6px">
          <?php if ($pagina > 1): ?><a class="btn btn--sm" href="<?= e($link(['pagina' => $pagina - 1])) ?>">← Anterior</a><?php endif; ?>
          <?php if ($pagina < $total_paginas): ?><a class="btn btn--sm" href="<?= e($link(['pagina' => $pagina + 1])) ?>">Próxima →</a><?php endif; ?>
        </span>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
