<?php
/**
 * O FAROL - Pautas (mini-CRM)
 * Funil: nova → em análise → atribuída → em produção → publicada, com responsável, prazo e prioridade.
 * Equipe de edição gerencia tudo; colaboradores veem apenas as pautas atribuídas a eles.
 */
declare(strict_types=1);
$admin_title = "Pautas";
$admin_breadcrumb = "Pautas";
require_once __DIR__ . '/header.php';

$pdo = getDBConnection();
$mensagem = $_GET['msg'] ?? '';
$erro = $_GET['erro'] ?? '';
$erro_carga = '';
$pode_gerir = can('pautas.gerir');
$meu_id = user_id();

/** Fase derivada do status da pauta + status da matéria vinculada. */
$fase_da_pauta = static function (array $p): string {
    $st = (string)($p['status'] ?? 'pendente');
    if ($st === 'descartada') { return 'recusada'; }
    if ($st === 'pendente') { return 'nova'; }
    if ($st === 'em_analise') { return 'analise'; }
    $ns = (string)($p['noticia_status'] ?? '');
    if ($ns === '') { return 'atribuida'; }
    if ($ns === 'publicado') { return 'publicada'; }
    if ($ns === 'arquivado') { return 'arquivada'; }
    return 'producao';
};

// ---------- Ações (todas via POST + CSRF) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    $acao = (string)($_POST['acao_pauta'] ?? '');
    $pId = (int)($_POST['pauta_id'] ?? 0);
    $voltar = BASE_URL . '/admin/pautas.php' . (!empty($_POST['filtro_atual']) ? '?filtro=' . urlencode((string)$_POST['filtro_atual']) : '');
    $sep = str_contains($voltar, '?') ? '&' : '?';

    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = 'Sessão inválida ou expirada. Tente novamente.';
    } elseif ($pId <= 0) {
        $erro = 'Pauta inválida.';
    } else {
        try {
            $stP = $pdo->prepare("SELECT p.*, n.status AS noticia_status FROM pautas_sugestoes p LEFT JOIN noticias n ON n.id = p.noticia_id WHERE p.id = ?");
            $stP->execute([$pId]);
            $pauta = $stP->fetch();
            if (!$pauta) {
                $erro = 'Pauta não encontrada.';
            } elseif (in_array($acao, ['em_analise', 'recusada', 'reabrir'], true)) {
                if (!$pode_gerir) { negar_acesso(); }
                $novo = ['em_analise' => 'em_analise', 'recusada' => 'descartada', 'reabrir' => 'pendente'][$acao];
                $pdo->prepare("UPDATE pautas_sugestoes SET status = ?, atualizado_em = NOW() WHERE id = ?")->execute([$novo, $pId]);
                log_audit('pauta_' . $acao, 'pautas_sugestoes', $pId, "Pauta '" . mb_substr((string)$pauta['titulo_sugestao'], 0, 80) . "' → {$novo}");
                header('Location: ' . $voltar . $sep . 'msg=' . urlencode('Status da pauta atualizado.'));
                exit;
            } elseif ($acao === 'salvar_crm') {
                if (!$pode_gerir) { negar_acesso(); }
                $resp = (int)($_POST['responsavel_id'] ?? 0);
                $prazo = trim((string)($_POST['prazo'] ?? ''));
                $prazo_sql = ($prazo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $prazo) && strtotime($prazo) !== false) ? $prazo : null;
                $prio = in_array($_POST['prioridade'] ?? '', ['baixa', 'normal', 'alta'], true) ? $_POST['prioridade'] : 'normal';
                $notas = mb_substr(trim((string)($_POST['notas_redacao'] ?? '')), 0, 2000);
                $aprovar = ($_POST['aprovar'] ?? '') === '1';

                if ($resp > 0) {
                    $chk = $pdo->prepare("SELECT id FROM usuarios WHERE id = ? AND ativo = 1");
                    $chk->execute([$resp]);
                    if (!$chk->fetch()) { $resp = 0; }
                }
                if ($aprovar && $resp === 0) {
                    $erro = 'Para aprovar a pauta, escolha quem será o responsável pela matéria.';
                } else {
                    $novo_status = $aprovar ? 'aprovada' : (string)$pauta['status'];
                    $pdo->prepare("UPDATE pautas_sugestoes SET responsavel_id = ?, prazo = ?, prioridade = ?, notas_redacao = ?, status = ?, atualizado_em = NOW() WHERE id = ?")
                        ->execute([$resp ?: null, $prazo_sql, $prio, $notas !== '' ? $notas : null, $novo_status, $pId]);
                    log_audit($aprovar ? 'pauta_aprovada' : 'pauta_atribuicao', 'pautas_sugestoes', $pId,
                        "Pauta '" . mb_substr((string)$pauta['titulo_sugestao'], 0, 80) . "' " . ($aprovar ? 'aprovada' : 'atualizada') . " (responsável #{$resp}, prazo " . ($prazo_sql ?? 'sem prazo') . ", prioridade {$prio})");
                    header('Location: ' . $voltar . $sep . 'msg=' . urlencode($aprovar ? 'Pauta aprovada e atribuída.' : 'Dados da pauta atualizados.'));
                    exit;
                }
            } elseif ($acao === 'iniciar_materia') {
                $sou_responsavel = (int)($pauta['responsavel_id'] ?? 0) === $meu_id && $meu_id > 0;
                if (!$pode_gerir && !$sou_responsavel) { negar_acesso(); }
                if ($pauta['status'] !== 'aprovada') {
                    $erro = 'A pauta precisa ser aprovada e atribuída antes de iniciar a matéria.';
                } else {
                    $existente = (int)($pauta['noticia_id'] ?? 0);
                    if ($existente > 0) {
                        $stE = $pdo->prepare("SELECT id FROM noticias WHERE id = ?");
                        $stE->execute([$existente]);
                        if ($stE->fetch()) {
                            header('Location: ' . BASE_URL . '/admin/editor.php?id=' . $existente);
                            exit;
                        }
                    }
                    $catId = (int)($pdo->query("SELECT id FROM categorias WHERE ativo = 1 ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 0);
                    if ($catId <= 0) {
                        $erro = 'Cadastre ao menos uma categoria ativa antes de criar a matéria.';
                    } else {
                        $titulo = (string)$pauta['titulo_sugestao'];
                        $slug = farol_slug_unico($pdo, slugify($titulo));
                        $conteudo = "<p>" . nl2br(e((string)$pauta['descricao'])) . "</p>\n<p><em>Pauta sugerida por " . e((string)$pauta['nome_estudante']) . " (" . e((string)$pauta['turma_curso']) . ").</em></p>";
                        $dono = (int)($pauta['responsavel_id'] ?: $meu_id);
                        $pdo->prepare("INSERT INTO noticias (categoria_id, titulo, subtitulo, conteudo, slug, status, criado_por, criado_em) VALUES (?, ?, ?, ?, ?, 'rascunho', ?, NOW())")
                            ->execute([$catId, $titulo, 'Reportagem produzida a partir de sugestão da comunidade discente.', $conteudo, $slug, $dono]);
                        $novaId = (int)$pdo->lastInsertId();
                        try {
                            $pdo->prepare("INSERT INTO noticia_versoes (noticia_id, usuario_id, titulo, subtitulo, conteudo, imagem_capa, versao, motivo_alteracao, criado_em) VALUES (?, ?, ?, ?, ?, '', 1, 'Criada a partir de pauta', NOW())")
                                ->execute([$novaId, $meu_id ?: null, $titulo, 'Reportagem produzida a partir de sugestão da comunidade discente.', $conteudo]);
                        } catch (Exception $eV) {}
                        $pdo->prepare("UPDATE pautas_sugestoes SET noticia_id = ?, atualizado_em = NOW() WHERE id = ?")->execute([$novaId, $pId]);
                        log_audit('pauta_para_materia', 'pautas_sugestoes', $pId, "Pauta #{$pId} virou a matéria #{$novaId}");
                        header('Location: ' . BASE_URL . '/admin/editor.php?id=' . $novaId);
                        exit;
                    }
                }
            }
        } catch (Exception $e) {
            $erro = farol_erro_seguro($e, 'Não foi possível atualizar a pauta.');
        }
    }
}

// ---------- Dados ----------
$responsaveis = [];
$todas = [];
if ($pdo) {
    try {
        if ($pode_gerir) {
            $responsaveis = $pdo->query("SELECT id, nome, papel FROM usuarios WHERE ativo = 1 ORDER BY nome ASC")->fetchAll();
        }
        $sql = "SELECT p.*, u.nome AS responsavel_nome, n.status AS noticia_status, n.titulo AS noticia_titulo
                FROM pautas_sugestoes p
                LEFT JOIN usuarios u ON u.id = p.responsavel_id
                LEFT JOIN noticias n ON n.id = p.noticia_id";
        $params = [];
        if (!$pode_gerir) {
            $sql .= " WHERE p.responsavel_id = ? AND p.status = 'aprovada'";
            $params[] = $meu_id;
        }
        $sql .= " ORDER BY p.id DESC LIMIT 500";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $todas = $st->fetchAll();
    } catch (Exception $e) {
        $erro_carga = farol_erro_seguro($e, 'Falha ao consultar as pautas.');
    }
}

$hoje = date('Y-m-d');
$contagem = ['nova' => 0, 'analise' => 0, 'atribuida' => 0, 'producao' => 0, 'publicada' => 0, 'recusada' => 0, 'arquivada' => 0, 'atrasadas' => 0];
$linhas = [];
foreach ($todas as $p) {
    $fase = $fase_da_pauta($p);
    $contagem[$fase]++;
    $atrasada = !empty($p['prazo']) && $p['prazo'] < $hoje && in_array($fase, ['atribuida', 'producao'], true);
    if ($atrasada) { $contagem['atrasadas']++; }
    $p['_fase'] = $fase;
    $p['_atrasada'] = $atrasada;
    $linhas[] = $p;
}

$filtro = (string)($_GET['filtro'] ?? 'todas');
$filtros_validos = ['todas', 'novas', 'analise', 'atribuidas', 'producao', 'atrasadas', 'publicadas', 'recusadas'];
if (!in_array($filtro, $filtros_validos, true)) { $filtro = 'todas'; }
$resp_filtro = $pode_gerir ? (int)($_GET['resp'] ?? 0) : 0;

$pautas_lista = [];
foreach ($linhas as $p) {
    $ok = match ($filtro) {
        'novas'      => $p['_fase'] === 'nova',
        'analise'    => $p['_fase'] === 'analise',
        'atribuidas' => $p['_fase'] === 'atribuida',
        'producao'   => $p['_fase'] === 'producao',
        'atrasadas'  => $p['_atrasada'],
        'publicadas' => $p['_fase'] === 'publicada',
        'recusadas'  => $p['_fase'] === 'recusada',
        default      => true,
    };
    if ($ok && $resp_filtro > 0 && (int)($p['responsavel_id'] ?? 0) !== $resp_filtro) { $ok = false; }
    if (!$ok) { continue; }

    $nomeAluno = (string)($p['nome_estudante'] ?? 'Estudante');
    $desc = (string)($p['descricao'] ?? '');
    $justificativa = '';
    if (str_contains($desc, '[POR QUE ESSA PAUTA É IMPORTANTE?]')) {
        $partes = explode('[POR QUE ESSA PAUTA É IMPORTANTE?]', $desc);
        $desc = trim($partes[0]);
        $justificativa = trim($partes[1] ?? '');
    }
    $pautas_lista[] = [
        'id' => (int)$p['id'],
        'sigla' => strtoupper(mb_substr($nomeAluno, 0, 2)),
        'titulo' => (string)($p['titulo_sugestao'] ?? 'Sugestão sem título'),
        'aluno' => $nomeAluno,
        'categoria' => ucfirst(str_replace('_', ' ', (string)($p['tipo_sugestao'] ?? 'geral'))),
        'turma' => (string)($p['turma_curso'] ?? ''),
        'data' => ui_date($p['criado_em'] ?? null),
        'fase' => $p['_fase'],
        'atrasada' => $p['_atrasada'],
        'descricao' => $desc,
        'justificativa' => $justificativa,
        'responsavel_id' => (int)($p['responsavel_id'] ?? 0),
        'responsavel' => (string)($p['responsavel_nome'] ?? ''),
        'prazo' => (string)($p['prazo'] ?? ''),
        'prazo_br' => !empty($p['prazo']) ? date('d/m/Y', strtotime((string)$p['prazo'])) : '',
        'prioridade' => (string)($p['prioridade'] ?? 'normal'),
        'notas' => (string)($p['notas_redacao'] ?? ''),
        'noticia_id' => (int)($p['noticia_id'] ?? 0),
        'noticia_status' => (string)($p['noticia_status'] ?? ''),
    ];
}

$fases = [
    'nova' => ['Nova', 'info'], 'analise' => ['Em análise', 'neutral'], 'atribuida' => ['Atribuída', 'warn'],
    'producao' => ['Em produção', 'brand'], 'publicada' => ['Publicada', 'ok'], 'recusada' => ['Recusada', 'bad'], 'arquivada' => ['Matéria arquivada', 'neutral'],
];
$prio_rot = ['baixa' => 'Baixa', 'normal' => 'Normal', 'alta' => 'Alta'];
$selecionada = $pautas_lista[0] ?? null;
$tab = static fn(string $chave, string $rotulo, int $n = -1) => '<a href="?filtro=' . $chave . ($GLOBALS['resp_filtro'] ? '&resp=' . (int)$GLOBALS['resp_filtro'] : '') . '" class="tab ' . ($GLOBALS['filtro'] === $chave ? 'is-active' : '') . '">' . htmlspecialchars($rotulo, ENT_QUOTES, 'UTF-8') . ($n >= 0 ? ' <span class="tab__count">' . $n . '</span>' : '') . '</a>';
?>

<?= ui_page_header($pode_gerir ? 'Pautas' : 'Minhas pautas', $pode_gerir ? 'Da sugestão da comunidade à matéria publicada: avalie, atribua um responsável, defina prazo e acompanhe cada etapa.' : 'Pautas atribuídas a você pela redação. Abra a matéria para escrever e acompanhe os prazos.') ?>

<?= ui_alerts((string)$mensagem, (string)$erro) ?>
<?php if ($erro_carga !== ''): ?><?= ui_load_error($erro_carga) ?><?php endif; ?>

<?php if ($pode_gerir): ?>
<div class="card card--flush pautas-overview" style="margin-bottom:18px">
  <div class="kpi-strip">
    <div class="kpi-cell"><div class="kpi-cell__top"><span>Novas</span><?= ui_icon('inbox', 'ic--sm') ?></div><div class="kpi-cell__val"><?= $contagem['nova'] ?></div><div class="kpi-cell__meta"><?= $contagem['analise'] ?> em análise</div></div>
    <div class="kpi-cell"><div class="kpi-cell__top"><span>Atribuídas</span><?= ui_icon('user-check', 'ic--sm') ?></div><div class="kpi-cell__val"><?= $contagem['atribuida'] ?></div><div class="kpi-cell__meta">aguardando início</div></div>
    <div class="kpi-cell"><div class="kpi-cell__top"><span>Em produção</span><?= ui_icon('pen', 'ic--sm') ?></div><div class="kpi-cell__val"><?= $contagem['producao'] ?></div><div class="kpi-cell__meta"><?= $contagem['atrasadas'] ?> com prazo vencido</div></div>
    <div class="kpi-cell"><div class="kpi-cell__top"><span>Publicadas</span><?= ui_icon('check-c', 'ic--sm') ?></div><div class="kpi-cell__val"><?= $contagem['publicada'] ?></div><div class="kpi-cell__meta"><?= $contagem['recusada'] ?> recusadas</div></div>
  </div>
</div>

<nav class="tabs pautas-filters" aria-label="Filtrar pautas">
  <?= $tab('todas', 'Todas', count($todas)) ?>
  <?= $tab('novas', 'Novas', $contagem['nova']) ?>
  <?= $tab('analise', 'Em análise', $contagem['analise']) ?>
  <?= $tab('atribuidas', 'Atribuídas', $contagem['atribuida']) ?>
  <?= $tab('producao', 'Em produção', $contagem['producao']) ?>
  <?= $tab('atrasadas', 'Atrasadas', $contagem['atrasadas']) ?>
  <?= $tab('publicadas', 'Publicadas', $contagem['publicada']) ?>
  <?= $tab('recusadas', 'Recusadas', $contagem['recusada']) ?>
</nav>
<form method="GET" class="pautas-toolbar">
  <input type="hidden" name="filtro" value="<?= e($filtro) ?>">
  <label class="label" for="f-resp" style="margin:0">Responsável</label>
  <select id="f-resp" name="resp" class="select" style="max-width:240px" onchange="this.form.submit()">
    <option value="0">Todos</option>
    <?php foreach ($responsaveis as $r): ?><option value="<?= (int)$r['id'] ?>" <?= $resp_filtro === (int)$r['id'] ? 'selected' : '' ?>><?= e($r['nome']) ?></option><?php endforeach; ?>
  </select>
</form>
<?php endif; ?>

<?php if (empty($pautas_lista)): ?>
  <div class="card">
    <?= ui_empty('inbox', $pode_gerir ? 'Nenhuma pauta por aqui' : 'Nenhuma pauta atribuída a você', $pode_gerir ? 'Quando os estudantes enviarem pautas pelo portal, elas aparecerão nesta caixa de entrada.' : 'Quando a redação atribuir uma pauta a você, ela aparece aqui com o prazo.') ?>
  </div>
<?php else: ?>
  <div class="split split--even pautas-workspace" style="grid-template-columns: minmax(0, 5fr) minmax(0, 7fr)">
    <div class="stack stack--sm pautas-inbox" id="lista-pautas">
      <?php foreach ($pautas_lista as $i => $p): [$rot, $tom] = $fases[$p['fase']]; ?>
        <button type="button" class="inbox-item <?= $i === 0 ? 'is-selected' : '' ?>" data-pauta="<?= e((string)json_encode($p, JSON_UNESCAPED_UNICODE)) ?>">
          <span class="avatar avatar--soft"><?= e($p['sigla']) ?></span>
          <span class="grow">
            <span class="row row--between" style="align-items:flex-start;gap:8px">
              <span class="cell__title"><?= e($p['titulo']) ?></span>
              <span class="faint text-xs t-nowrap"><?= e($p['data']) ?></span>
            </span>
            <span class="cell__meta" style="display:block;margin-top:2px"><?= e($p['aluno']) ?> · <?= e($p['categoria']) ?></span>
            <span style="display:flex;gap:6px;flex-wrap:wrap;margin-top:8px">
              <?= ui_badge($rot, $tom) ?>
              <?php if ($p['atrasada']): ?><?= ui_badge('Prazo vencido', 'bad') ?><?php endif; ?>
              <?php if ($p['prioridade'] === 'alta'): ?><?= ui_badge('Prioridade alta', 'accent') ?><?php endif; ?>
              <?php if ($p['responsavel'] !== ''): ?><span class="faint text-xs"><?= ui_icon('user', 'ic--sm') ?> <?= e($p['responsavel']) ?><?= $p['prazo_br'] !== '' ? ' · até ' . e($p['prazo_br']) : '' ?></span><?php endif; ?>
            </span>
          </span>
        </button>
      <?php endforeach; ?>
    </div>

    <div class="card pauta-detail" id="painel-detalhe" style="position:static;max-height:none;overflow:visible">
      <div class="card__body stack">
        <div>
          <span id="d-badges"></span>
          <h2 id="d-titulo" style="font-size:22px;line-height:1.3;font-weight:700;margin-top:10px"></h2>
          <p class="muted text-sm" style="margin-top:4px">Enviado por <strong id="d-aluno"></strong> · <span id="d-data"></span></p>
        </div>
        <div class="info-grid">
          <div><small>Categoria</small><span class="strong" id="d-categoria"></span></div>
          <div><small>Turma</small><span class="strong" id="d-turma"></span></div>
          <div><small>Responsável / prazo</small><span class="strong" id="d-resp"></span></div>
        </div>
        <div><h4 class="strong" style="margin-bottom:6px">Descrição da sugestão</h4><p class="muted" style="white-space:pre-line;line-height:1.65" id="d-descricao"></p></div>
        <div id="d-just-wrap"><h4 class="strong" style="margin-bottom:6px">Por que essa pauta é importante?</h4><p class="muted" style="white-space:pre-line;line-height:1.65" id="d-justificativa"></p></div>

        <?php if ($pode_gerir): ?>
        <form method="POST" id="form-crm" class="stack stack--sm" style="border-top:1px solid var(--line);padding-top:14px">
          <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
          <input type="hidden" name="acao_pauta" value="salvar_crm">
          <input type="hidden" name="filtro_atual" value="<?= e($filtro) ?>">
          <input type="hidden" name="pauta_id" class="js-pauta-id" value="0">
          <h4 class="strong">Responsável e prazo</h4>
          <div class="form-grid">
            <div class="field">
              <label class="label" for="c-resp">Responsável pela matéria</label>
              <select id="c-resp" name="responsavel_id" class="select">
                <option value="0">— Sem responsável —</option>
                <?php foreach ($responsaveis as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['nome']) ?> (<?= e(ui_role_label($r['papel'])) ?>)</option><?php endforeach; ?>
              </select>
            </div>
            <div class="field"><label class="label" for="c-prazo">Prazo de entrega</label><input type="date" id="c-prazo" name="prazo" class="input"></div>
            <div class="field">
              <label class="label" for="c-prio">Prioridade</label>
              <select id="c-prio" name="prioridade" class="select"><?php foreach ($prio_rot as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select>
            </div>
          </div>
          <div class="field"><label class="label" for="c-notas">Orientações da redação</label><textarea id="c-notas" name="notas_redacao" rows="3" class="textarea" placeholder="Enfoque, fontes sugeridas, formato esperado…"></textarea></div>
          <div class="row row--wrap">
            <button type="submit" name="aprovar" value="1" class="btn btn--primary" id="btn-aprovar"><?= ui_icon('check', 'ic--sm') ?> Aprovar e atribuir</button>
            <button type="submit" class="btn" id="btn-salvar-crm"><?= ui_icon('save', 'ic--sm') ?> Salvar atribuição</button>
          </div>
        </form>
        <?php endif; ?>
      </div>

      <div class="card__foot" style="justify-content:flex-end">
        <?php if ($pode_gerir): ?>
        <form method="POST" class="row row--wrap" id="form-status">
          <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
          <input type="hidden" name="filtro_atual" value="<?= e($filtro) ?>">
          <input type="hidden" name="pauta_id" class="js-pauta-id" value="0">
          <button type="submit" name="acao_pauta" value="recusada" class="btn btn--danger" id="btn-recusar" onclick="return confirm('Recusar esta pauta?');">Recusar</button>
          <button type="submit" name="acao_pauta" value="em_analise" class="btn" id="btn-analise">Marcar em análise</button>
          <button type="submit" name="acao_pauta" value="reabrir" class="btn" id="btn-reabrir">Reabrir pauta</button>
        </form>
        <?php endif; ?>
        <form method="POST" id="form-iniciar" style="display:inline">
          <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
          <input type="hidden" name="acao_pauta" value="iniciar_materia">
          <input type="hidden" name="pauta_id" class="js-pauta-id" value="0">
          <button type="submit" class="btn btn--primary" id="btn-iniciar"><?= ui_icon('pen', 'ic--sm') ?> Iniciar matéria</button>
        </form>
        <a href="#" class="btn btn--primary" id="btn-abrir-materia"><?= ui_icon('external', 'ic--sm') ?> Abrir matéria</a>
      </div>
    </div>
  </div>

  <script>
  (function () {
    var fases = <?= json_encode(array_map(static fn($f) => ['r' => $f[0], 't' => $f[1]], $fases), JSON_UNESCAPED_UNICODE) ?>;
    var prio = <?= json_encode($prio_rot, JSON_UNESCAPED_UNICODE) ?>;
    var podeGerir = <?= $pode_gerir ? 'true' : 'false' ?>;
    var meuId = <?= (int)$meu_id ?>;
    var editorUrl = <?= json_encode(BASE_URL . '/admin/editor.php?id=') ?>;
    var lista = document.getElementById('lista-pautas');
    function $(id) { return document.getElementById(id); }
    function set(id, t) { var el = $(id); if (el) { el.textContent = t || ''; } }
    function mostrar(id, on) { var el = $(id); if (el) { el.hidden = !on; el.style.display = on ? '' : 'none'; } }
    function badge(txt, tom) { var s = document.createElement('span'); s.className = 'badge' + (tom && tom !== 'neutral' ? ' badge--' + tom : ''); s.textContent = txt; return s; }

    function render(p) {
      var b = $('d-badges'); b.innerHTML = '';
      var f = fases[p.fase] || { r: p.fase, t: 'neutral' };
      b.appendChild(badge(f.r, f.t));
      if (p.atrasada) { b.appendChild(document.createTextNode(' ')); b.appendChild(badge('Prazo vencido', 'bad')); }
      if (p.prioridade === 'alta') { b.appendChild(document.createTextNode(' ')); b.appendChild(badge('Prioridade alta', 'accent')); }
      set('d-titulo', p.titulo); set('d-aluno', p.aluno); set('d-data', p.data);
      set('d-categoria', p.categoria); set('d-turma', p.turma);
      set('d-resp', (p.responsavel || 'Sem responsável') + (p.prazo_br ? ' · até ' + p.prazo_br : ''));
      set('d-descricao', p.descricao); set('d-justificativa', p.justificativa);
      mostrar('d-just-wrap', !!p.justificativa);
      Array.prototype.forEach.call(document.querySelectorAll('.js-pauta-id'), function (i) { i.value = p.id; });

      if (podeGerir) {
        $('c-resp').value = String(p.responsavel_id || 0);
        $('c-prazo').value = p.prazo || '';
        $('c-prio').value = p.prioridade || 'normal';
        $('c-notas').value = p.notas || '';
        var triagem = (p.fase === 'nova' || p.fase === 'analise');
        mostrar('form-crm', p.fase !== 'recusada');
        mostrar('btn-aprovar', triagem);
        mostrar('btn-salvar-crm', !triagem);
        mostrar('btn-recusar', triagem || p.fase === 'atribuida');
        mostrar('btn-analise', p.fase === 'nova');
        mostrar('btn-reabrir', p.fase === 'recusada');
        mostrar('form-status', p.fase !== 'publicada' && p.fase !== 'producao' && p.fase !== 'arquivada');
      }
      var iniciar = (p.fase === 'atribuida') && (podeGerir || p.responsavel_id === meuId);
      mostrar('form-iniciar', iniciar);
      var abrir = $('btn-abrir-materia');
      var temMateria = p.noticia_id > 0;
      mostrar('btn-abrir-materia', temMateria);
      if (temMateria) { abrir.href = editorUrl + encodeURIComponent(p.noticia_id); }
    }

    lista.addEventListener('click', function (ev) {
      var item = ev.target.closest('.inbox-item');
      if (!item) { return; }
      Array.prototype.forEach.call(lista.querySelectorAll('.inbox-item'), function (el) { el.classList.remove('is-selected'); });
      item.classList.add('is-selected');
      render(JSON.parse(item.getAttribute('data-pauta')));
      if (window.innerWidth < 1024) { $('painel-detalhe').scrollIntoView({ behavior: 'smooth', block: 'start' }); }
    });
    var primeiro = lista.querySelector('.inbox-item');
    if (primeiro) { render(JSON.parse(primeiro.getAttribute('data-pauta'))); }
  })();
  </script>
<?php endif; ?>

<?php require_once __DIR__ . '/footer.php'; ?>
