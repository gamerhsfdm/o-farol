<?php
/**
 * O FAROL - Editor de Notícias
 * Folha de redação (título, subtítulo, corpo) + painel lateral de publicação, capa e URL.
 */
declare(strict_types=1);
$admin_title = "Editor de notícias";
$admin_breadcrumb = ((int)($_GET['id'] ?? 0) > 0) ? "Editar reportagem" : "Nova reportagem";
require_once __DIR__ . '/header.php';

$pdo = getDBConnection();
$mensagem = '';
$erro = '';
$erro_carga = '';

$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);

// Lista de categorias do banco
$lista_categorias = [];
if ($pdo) {
    try {
        $stmtCat = $pdo->query("SELECT id, nome, slug FROM categorias WHERE ativo = 1 ORDER BY nome ASC");
        $lista_categorias = $stmtCat->fetchAll();
    } catch (Exception $e) {
        $erro_carga = $erro_carga ?: farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }
}

// Lista de autores
$lista_autores = [];
if ($pdo) {
    try {
        $stmtAut = $pdo->query("SELECT id, nome, cargo, turma FROM autores WHERE ativo = 1 ORDER BY nome ASC");
        $lista_autores = $stmtAut->fetchAll();
    } catch (Exception $e) {
        $erro_carga = $erro_carga ?: farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }
}

// Lista de mídias para inserção direta no corpo
$lista_midias = [];
if ($pdo) {
    try {
        $stmtMid = $pdo->query("SELECT id, nome_arquivo, caminho, tipo_mime, alt_text, legenda, credito FROM media_library ORDER BY id DESC LIMIT 40");
        $lista_midias = $stmtMid->fetchAll();
    } catch (Exception $e) {}
}

// Lista de edições para vínculo
$lista_edicoes = [];
if ($pdo) {
    try {
        $stmtEd = $pdo->query("SELECT id, numero, titulo, mes_ano FROM edicoes ORDER BY numero DESC");
        $lista_edicoes = $stmtEd->fetchAll();
    } catch (Exception $e) {}
}

// Valores iniciais de uma nova reportagem (em branco) ou carregamento de notícia existente
$noticia = [
    'id' => 0,
    'categoria_id' => 0,
    'categoria_nome' => '',
    'edicao_id' => null,
    'titulo' => '',
    'subtitulo' => '',
    'conteudo' => '',
    'chapeu' => '',
    'citacao_destaque' => '',
    'citacao_autor' => '',
    'legenda_capa' => '',
    'credito_foto' => '',
    'posicao_homepage' => 'nenhuma',
    'ordem_home' => 0,
    'meta_keywords' => '',
    'meta_description' => '',
    'autor_id' => 0,
    'autor_nome' => '',
    'autores_ids' => [],
    'tempo_leitura' => 5,
    'professor_orientador' => '',
    'imagem_capa' => '',
    'slug' => '',
    'status' => 'rascunho',
    'ajustes_solicitados' => 0,
    'checagem_fatos' => ''
];
if ($id === 0 && isset($_GET['cat_id'])) {
    $noticia['categoria_id'] = (int)$_GET['cat_id'];
}

// Se tiver ID, busca do banco
if ($id > 0 && $pdo) {
    try {
        $stmtNot = $pdo->prepare("SELECT n.*, c.nome as categoria_nome FROM noticias n JOIN categorias c ON n.categoria_id = c.id WHERE n.id = ?");
        $stmtNot->execute([$id]);
        $bdNot = $stmtNot->fetch();
        if ($bdNot && !can_edit_noticia($bdNot)) {
            header('Location: ' . BASE_URL . '/admin/noticias.php?erro=' . urlencode('Você só pode editar as suas próprias matérias enquanto estiverem em rascunho ou revisão.'));
            exit;
        }
        if ($bdNot) {
            $noticia = array_merge($noticia, $bdNot);
            // Autores vinculados à reportagem (N:N)
            $stmtAu = $pdo->prepare("SELECT a.id, a.nome FROM autores a JOIN noticia_autores na ON a.id = na.autor_id WHERE na.noticia_id = ?");
            $stmtAu->execute([$id]);
            $autoresVincs = $stmtAu->fetchAll();
            $noticia['autores_ids'] = array_column($autoresVincs, 'id');
            if (!empty($autoresVincs)) {
                $noticia['autor_id'] = $autoresVincs[0]['id'];
                $noticia['autor_nome'] = implode(' e ', array_column($autoresVincs, 'nome'));
            }
        } else {
            $erro = "Reportagem não encontrada.";
            $id = 0;
        }
    } catch (Exception $e) {
        $erro_carga = $erro_carga ?: farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }
}

// Notas editoriais em aberto (entram no checklist de publicação)
$notas_abertas = 0;
if ($id > 0 && $pdo) {
    try {
        $stN = $pdo->prepare("SELECT COUNT(*) FROM noticia_notas WHERE noticia_id = ? AND status_resolvido = 0");
        $stN->execute([$id]);
        $notas_abertas = (int)$stN->fetchColumn();
    } catch (Exception $e) {
        $notas_abertas = 0;
    }
}
$status_atual_bd = (string)($noticia['status'] ?? 'rascunho');

// Banco de fontes (v3) e correções públicas
$fontes_lista = [];
$noticia['fontes_ids'] = [];
$correcoes_lista = [];
if ($pdo) {
    try {
        $fontes_lista = $pdo->query("SELECT id, nome, funcao, instituicao, menor_de_idade FROM fontes WHERE ativo = 1 ORDER BY nome ASC LIMIT 400")->fetchAll();
        if ($id > 0) {
            $stF = $pdo->prepare("SELECT fonte_id FROM noticia_fontes WHERE noticia_id = ?");
            $stF->execute([$id]);
            $noticia['fontes_ids'] = array_map('intval', $stF->fetchAll(PDO::FETCH_COLUMN));
            $stC = $pdo->prepare("SELECT c.id, c.tipo, c.texto, c.criado_em, u.nome AS autor FROM noticia_correcoes c LEFT JOIN usuarios u ON u.id = c.criado_por WHERE c.noticia_id = ? ORDER BY c.criado_em DESC, c.id DESC");
            $stC->execute([$id]);
            $correcoes_lista = $stC->fetchAll();
        }
    } catch (Exception $e) {
        // tabelas da v3 ainda não criadas
    }
}

// As colunas novas (pedido de ajustes e checagem de fatos) são criadas pela atualização automática do banco
$col_extra = false;
if ($pdo && function_exists('farol_coluna_existe')) {
    try {
        $col_extra = farol_coluna_existe($pdo, 'noticias', 'ajustes_solicitados') && farol_coluna_existe($pdo, 'noticias', 'checagem_fatos');
    } catch (Throwable $e) {
        $col_extra = false;
    }
}

// Processar Salvamento via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_salvar'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = 'Não foi possível validar a solicitação. Atualize a página e tente novamente.';
    } else {
    $acao = $_POST['acao_salvar']; // 'rascunho', 'revisao', 'aprovado', 'agendado', 'publicar', 'arquivar', 'ajustes'
    // O seletor "Status editorial" pode pedir agendamento junto com o botão principal
    if (($_POST['acao_override'] ?? '') === 'agendado') {
        $acao = 'agendado';
    }
    $status_novo = match($acao) {
        'ajustes' => 'rascunho',
        'publicar' => 'publicado',
        'revisao' => 'revisao',
        'aprovado' => 'aprovado',
        'agendado' => 'agendado',
        'arquivar' => 'arquivado',
        default => 'rascunho'
    };

    $devolver_ajustes = ($acao === 'ajustes');
    $nota_ajustes = trim((string)($_POST['nota_ajustes'] ?? ''));
    $checagem_json = isset($_POST['checagem_fatos']) ? farol_checagem_normalizar((string)$_POST['checagem_fatos']) : null;

    $agendado_para_input = trim($_POST['agendado_para'] ?? '');
    $agendado_para = (!empty($agendado_para_input) && strtotime($agendado_para_input) !== false) ? date('Y-m-d H:i:s', strtotime($agendado_para_input)) : null;

    $titulo = trim($_POST['titulo'] ?? '');
    $subtitulo = trim($_POST['subtitulo'] ?? '');
    $conteudo = sanitize_html_content($_POST['conteudo'] ?? '');
    $categoria_id = (int)($_POST['categoria_id'] ?? 1);
    $edicao_id = !empty($_POST['edicao_id']) ? (int)$_POST['edicao_id'] : null;
    $chapeu = trim($_POST['chapeu'] ?? '');
    $citacao_destaque = trim($_POST['citacao_destaque'] ?? '');
    $citacao_autor = trim($_POST['citacao_autor'] ?? '');
    $legenda_capa = trim($_POST['legenda_capa'] ?? '');
    $capa_foco = trim($_POST['capa_foco'] ?? '50% 50%');
    if (!preg_match('/^\d{1,3}%\s+\d{1,3}%$/', $capa_foco)) { $capa_foco = '50% 50%'; }
    $credito_foto = trim($_POST['credito_foto'] ?? '');
    $posicao_homepage = trim($_POST['posicao_homepage'] ?? 'nenhuma');
    $ordem_home = (int)($_POST['ordem_home'] ?? 0);
    $meta_keywords = trim($_POST['meta_keywords'] ?? '');
    $meta_description = trim($_POST['meta_description'] ?? '');

    $autores_selecionados = array_map('intval', (array)($_POST['autores_ids'] ?? []));
    $fontes_enviadas = isset($_POST['fontes_form']);
    $fontes_selecionadas = array_map('intval', (array)($_POST['fontes_ids'] ?? []));
    if (empty($autores_selecionados) && !empty($_POST['autor_id'])) {
        $autores_selecionados[] = (int)$_POST['autor_id'];
    }

    $orientador = trim($_POST['professor_orientador'] ?? '');
    $slug = trim($_POST['slug'] ?? '');
    if (empty($slug)) {
        $slug = slugify($titulo);
    }
    $imagem_capa = trim($_POST['imagem_capa'] ?? '');
    $tempo_leitura = (int)($_POST['tempo_leitura'] ?? 5);

    $forcar_checklist = ($_POST['forcar_checklist'] ?? '') === '1';
    $aviso_checklist = '';

    if (empty($titulo)) {
        $erro = "O título da reportagem não pode ficar em branco.";
    } elseif ($devolver_ajustes && !($id > 0 && can('noticias.editar_todas') && $status_atual_bd === 'revisao')) {
        $erro = "Só a orientação pode devolver para ajustes uma matéria que está em revisão.";
    } elseif ($devolver_ajustes && $nota_ajustes === '') {
        $erro = "Descreva os ajustes pedidos ao autor.";
    } elseif (!can_set_status($status_novo)) {
        $erro = "Seu papel não permite colocar a matéria no status \"" . farol_rotulo_status($status_novo) . "\".";
    } else {
        if ($pdo) {
            try {
                // Checklist de publicação: se houver pendências obrigatórias, o texto é salvo mas o status não avança
                $av = farol_avaliar_transicao([
                    'titulo' => $titulo, 'subtitulo' => $subtitulo, 'conteudo' => $conteudo,
                    'categoria_id' => $categoria_id, 'imagem_capa' => $imagem_capa, 'legenda_capa' => $legenda_capa,
                    'credito_foto' => $credito_foto, 'meta_description' => $meta_description, 'meta_keywords' => $meta_keywords,
                    'professor_orientador' => $orientador,
                    'autores_qtd' => count(array_filter($autores_selecionados)), 'notas_abertas' => $notas_abertas,
                    'fontes_qtd' => $fontes_enviadas ? count(array_filter($fontes_selecionadas)) : null,
                ], $status_atual_bd, $status_novo, $forcar_checklist);
                if (!$av['permitido']) {
                    $aviso_checklist = 'Conteúdo salvo, mas o status não foi alterado. Pendências obrigatórias: ' . implode('; ', $av['bloqueios']) . '.';
                    $status_novo = ($id > 0) ? $status_atual_bd : 'rascunho';
                } elseif ($av['ignorado']) {
                    log_audit('checklist_ignorado', 'noticias', $id, 'Checklist ignorado ao ir para ' . $status_novo . ': ' . implode('; ', $av['bloqueios']));
                }
                if ($id > 0 && $status_novo === 'agendado' && $agendado_para === null) {
                    $aviso_checklist = 'Informe a data e a hora para agendar a publicação.';
                    $status_novo = $status_atual_bd;
                }
                $slug = farol_slug_unico($pdo, $slug, $id);
                if ($id > 0) {
                    $stmtUp = $pdo->prepare("UPDATE noticias SET categoria_id = ?, edicao_id = ?, titulo = ?, subtitulo = ?, conteudo = ?, chapeu = ?, citacao_destaque = ?, citacao_autor = ?, imagem_capa = ?, capa_foco = ?, legenda_capa = ?, credito_foto = ?, posicao_homepage = ?, ordem_home = ?, meta_keywords = ?, meta_description = ?, slug = ?, tempo_leitura = ?, professor_orientador = ?, status = ?, agendado_para = ?, publicado_em = CASE WHEN ? = 'publicado' AND publicado_em IS NULL THEN NOW() ELSE publicado_em END, atualizado_em = NOW() WHERE id = ?");
                    $stmtUp->execute([
                        $categoria_id, $edicao_id, $titulo, $subtitulo, $conteudo,
                        $chapeu, $citacao_destaque, $citacao_autor, $imagem_capa, $capa_foco,
                        $legenda_capa, $credito_foto, $posicao_homepage, $ordem_home,
                        $meta_keywords, $meta_description, $slug, $tempo_leitura,
                        $orientador, $status_novo, $agendado_para, $status_novo, $id
                    ]);

                    // Sincroniza autores na tabela pivô (N:N)
                    $stmtDelNa = $pdo->prepare("DELETE FROM noticia_autores WHERE noticia_id = ?");
                    $stmtDelNa->execute([$id]);
                    if (!empty($autores_selecionados)) {
                        $stmtInNa = $pdo->prepare("INSERT IGNORE INTO noticia_autores (noticia_id, autor_id) VALUES (?, ?)");
                        foreach ($autores_selecionados as $aId) {
                            if ($aId > 0) $stmtInNa->execute([$id, $aId]);
                        }
                    }

                    if ($fontes_enviadas) { farol_sincronizar_fontes($pdo, $id, $fontes_selecionadas); }

                    // Registra versão no histórico
                    try {
                        $stmtVer = $pdo->prepare("SELECT COALESCE(MAX(versao), 0) + 1 FROM noticia_versoes WHERE noticia_id = ?");
                        $stmtVer->execute([$id]);
                        $proximaVersao = (int)$stmtVer->fetchColumn();
                        $uid = $_SESSION['usuario_id'] ?? null;
                        $stmtInVer = $pdo->prepare("INSERT INTO noticia_versoes (noticia_id, usuario_id, titulo, subtitulo, conteudo, imagem_capa, versao, motivo_alteracao, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, 'Edição no CMS', NOW())");
                        $stmtInVer->execute([$id, $uid, $titulo, $subtitulo, $conteudo, $imagem_capa, $proximaVersao]);
                    } catch (Exception $eVer) {}

                    log_audit('editar_noticia', 'noticias', $id, "Reportagem '{$titulo}' atualizada");
                    $mensagem = "Reportagem atualizada com sucesso como " . strtoupper($status_novo) . "!";
                } else {
                    $stmtIn = $pdo->prepare("INSERT INTO noticias (categoria_id, edicao_id, titulo, subtitulo, conteudo, chapeu, citacao_destaque, citacao_autor, imagem_capa, capa_foco, legenda_capa, credito_foto, posicao_homepage, ordem_home, meta_keywords, meta_description, slug, tempo_leitura, professor_orientador, status, agendado_para, publicado_em, criado_em, criado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CASE WHEN ? = 'publicado' THEN NOW() ELSE NULL END, NOW(), ?)");
                    $stmtIn->execute([
                        $categoria_id, $edicao_id, $titulo, $subtitulo, $conteudo,
                        $chapeu, $citacao_destaque, $citacao_autor, $imagem_capa, $capa_foco,
                        $legenda_capa, $credito_foto, $posicao_homepage, $ordem_home,
                        $meta_keywords, $meta_description, $slug, $tempo_leitura,
                        $orientador, $status_novo, $agendado_para, $status_novo, user_id() ?: null
                    ]);
                    $id = (int)$pdo->lastInsertId();
                    
                    // Vincula autores na tabela pivô
                    if (!empty($autores_selecionados)) {
                        $stmtInNa = $pdo->prepare("INSERT IGNORE INTO noticia_autores (noticia_id, autor_id) VALUES (?, ?)");
                        foreach ($autores_selecionados as $aId) {
                            if ($aId > 0) $stmtInNa->execute([$id, $aId]);
                        }
                    }

                    if ($fontes_enviadas) { farol_sincronizar_fontes($pdo, $id, $fontes_selecionadas); }

                    // Versão inicial #1
                    try {
                        $uid = $_SESSION['usuario_id'] ?? null;
                        $stmtInVer = $pdo->prepare("INSERT INTO noticia_versoes (noticia_id, usuario_id, titulo, subtitulo, conteudo, imagem_capa, versao, motivo_alteracao, criado_em) VALUES (?, ?, ?, ?, ?, ?, 1, 'Versão inicial', NOW())");
                        $stmtInVer->execute([$id, $uid, $titulo, $subtitulo, $conteudo, $imagem_capa]);
                    } catch (Exception $eVer) {}

                    log_audit('criar_noticia', 'noticias', $id, "Nova reportagem '{$titulo}' criada");
                    $mensagem = "Reportagem criada e salva com sucesso como " . strtoupper($status_novo) . "!";
                }
                // Atualiza array em memória
                $noticia['titulo'] = $titulo;
                $noticia['subtitulo'] = $subtitulo;
                $noticia['conteudo'] = $conteudo;
                $noticia['categoria_id'] = $categoria_id;
                $noticia['imagem_capa'] = $imagem_capa;
                $noticia['slug'] = $slug;
                $noticia['status'] = $status_novo;
                $status_atual_bd = $status_novo;
                $noticia['autores_ids'] = $autores_selecionados;
                if ($fontes_enviadas) { $noticia['fontes_ids'] = $fontes_selecionadas; }
                if ($aviso_checklist !== '') {
                    $mensagem = '';
                }

                // Pedido de ajustes (flag) e checagem de fatos
                if ($col_extra && $id > 0) {
                    $flag_ajustes = $devolver_ajustes ? 1 : ($status_novo !== 'rascunho' ? 0 : (int)($noticia['ajustes_solicitados'] ?? 0));
                    if ($checagem_json !== null) {
                        $pdo->prepare("UPDATE noticias SET ajustes_solicitados = ?, checagem_fatos = ? WHERE id = ?")->execute([$flag_ajustes, $checagem_json, $id]);
                        $noticia['checagem_fatos'] = $checagem_json;
                    } else {
                        $pdo->prepare("UPDATE noticias SET ajustes_solicitados = ? WHERE id = ?")->execute([$flag_ajustes, $id]);
                    }
                    $noticia['ajustes_solicitados'] = $flag_ajustes;
                }
                if ($devolver_ajustes && $id > 0) {
                    $pdo->prepare("INSERT INTO noticia_notas (noticia_id, usuario_id, texto, status_resolvido, criado_em) VALUES (?, ?, ?, 0, NOW())")
                        ->execute([$id, user_id() ?: null, mb_substr($nota_ajustes, 0, 2000)]);
                    $notas_abertas++;
                    log_audit('devolver_ajustes', 'noticias', $id, 'Matéria devolvida ao autor para ajustes');
                    $mensagem = 'Matéria devolvida ao autor com o pedido de ajustes.';
                }
            } catch (Exception $e) {
                $erro = farol_erro_seguro($e, "Não foi possível salvar a reportagem. Tente novamente.");
            }
        } else {
            $mensagem = "Reportagem salva com sucesso (modo visual/demonstração)!";
        }
    }
    }
}
?>

<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/editor.css?v=<?= @filemtime(__DIR__ . '/../assets/css/editor.css') ?: 1 ?>">

<?php
// Ação principal contextual conforme papel e status atual
$acao_principal_val = 'revisao';
$acao_principal_lbl = 'Enviar para revisão';
if (can('noticias.publicar') && can_set_status('publicado')) {
    $acao_principal_val = 'publicar';
    $acao_principal_lbl = ($status_atual_bd === 'publicado') ? 'Atualizar publicação' : 'Publicar';
} elseif (can('noticias.aprovar') && can_set_status('aprovado')) {
    $acao_principal_val = 'aprovado';
    $acao_principal_lbl = 'Aprovar';
}
?>

<form method="POST" action="" id="form-editor" data-dirty-guard>
  <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
  <input type="hidden" name="id" value="<?= $id ?>">
  <input type="hidden" name="forcar_checklist" id="forcar-checklist" value="0">
  <input type="hidden" name="checagem_fatos" id="campo-checagem-fatos" value="<?= e((string)($noticia['checagem_fatos'] ?? '')) ?>">

  <!-- Barra superior enxuta -->
  <div class="ed-topbar">
    <div class="ed-topbar__left">
      <a href="<?= BASE_URL ?>/admin/noticias.php" class="btn btn--ghost btn--sm"><?= ui_icon('arrow-l', 'ic--sm') ?> Notícias</a>
      <?= str_replace('<span ', '<span data-dirty-flag ', $id > 0 ? ui_news_status((string)($noticia['status'] ?? 'rascunho')) : ui_badge('Nova reportagem', 'brand')) ?>

      <div class="preview-view-tabs" role="group" aria-label="Modo de Exibição">
        <button type="button" class="preview-tab-btn is-active" id="btn-mode-edit" onclick="setEditorMode('edit')">Editar</button>
        <button type="button" class="preview-tab-btn" id="btn-mode-split" onclick="setEditorMode('split')">Dividido</button>
        <button type="button" class="preview-tab-btn" id="btn-mode-preview" onclick="setEditorMode('preview')">Preview</button>
      </div>
    </div>

    <div class="ed-topbar__right">
      <span id="autosave-status" class="ed-autosave" aria-live="polite">
        <span class="ed-autosave__dot"></span>
        <span id="autosave-label">Pronto</span>
      </span>

      <button type="button" class="icon-btn icon-btn--sm" id="btn-toggle-zen" title="Recolher menu lateral" aria-label="Recolher menu lateral" aria-pressed="false">
        <?= ui_icon('layout', 'ic--sm') ?>
      </button>

      <button type="button" class="btn btn--sm" id="btn-toggle-drawer" aria-expanded="false" aria-controls="painel-lateral-editor" title="Configurações (Ctrl+.)">
        <?= ui_icon('sliders', 'ic--sm') ?> Painel <span id="btn-drawer-badge" class="badge badge--bad" style="display:none;height:18px;padding:0 5px;font-size:10.5px">0</span>
      </button>

      <!-- Menu secundário "..." -->
      <div class="dropdown" data-dropdown>
        <button type="button" class="icon-btn icon-btn--sm icon-btn--line" data-dropdown-toggle aria-label="Mais ações" aria-haspopup="true" aria-expanded="false">
          <?= ui_icon('more', 'ic--sm') ?>
        </button>
        <div class="dropdown__panel" style="min-width:210px">
          <button type="submit" name="acao_salvar" value="rascunho" class="dropdown__item" style="width:100%;border:0;background:transparent;text-align:left"<?= in_array($status_atual_bd, ['publicado', 'agendado'], true) ? ' onclick="return confirm(\'Esta matéria está no ar ou agendada. Salvar como rascunho vai tirá-la do ar. Continuar?\');"' : '' ?>>
            <?= ui_icon('save', 'ic--sm') ?> Salvar rascunho
          </button>
          <?php if ($id > 0): ?>
            <a href="<?= BASE_URL ?>/admin/preview.php?id=<?= $id ?>" target="_blank" rel="noopener" class="dropdown__item"><?= ui_icon('external', 'ic--sm') ?> Preview em nova aba</a>
            <?php if (!empty($noticia['slug']) && $noticia['status'] === 'publicado'): ?>
              <a href="<?= BASE_URL ?>/noticia.php?slug=<?= urlencode((string)$noticia['slug']) ?>" target="_blank" rel="noopener" class="dropdown__item"><?= ui_icon('eye', 'ic--sm') ?> Ver no portal</a>
            <?php endif; ?>
            <?= ui_acao_post('duplicar', (int)$id, ui_icon('copy', 'ic--sm') . ' Duplicar matéria', 'dropdown__item', ['formaction' => BASE_URL . '/admin/noticia-duplicar.php', 'style' => 'width:100%;border:0;background:transparent;text-align:left;cursor:pointer;font:inherit']) ?>
            <a href="<?= BASE_URL ?>/admin/history.php?id=<?= $id ?>" class="dropdown__item"><?= ui_icon('history', 'ic--sm') ?> Histórico de versões</a>
            <?php if ($status_atual_bd === 'revisao' && can('noticias.editar_todas')): ?>
              <button type="button" id="btn-devolver-ajustes" class="dropdown__item" style="width:100%;border:0;background:transparent;text-align:left"><?= ui_icon('restore', 'ic--sm') ?> Devolver para ajustes</button>
            <?php endif; ?>
          <?php endif; ?>
          <?php if (can('noticias.arquivar')): ?>
            <div class="dropdown__sep"></div>
            <button type="submit" name="acao_salvar" value="arquivar" class="dropdown__item dropdown__item--danger" style="width:100%;border:0;background:transparent;text-align:left" onclick="return confirm('Deseja arquivar esta notícia? Ela sairá do ar.');">
              <?= ui_icon('trash', 'ic--sm') ?> Arquivar matéria
            </button>
          <?php endif; ?>
        </div>
      </div>

      <!-- Ação principal contextual -->
      <button type="submit" name="acao_salvar" value="<?= e($acao_principal_val) ?>" class="btn btn--primary btn--sm">
        <?= e($acao_principal_lbl) ?>
      </button>
    </div>
  </div>

  <?= ui_alerts($mensagem, $erro, $aviso_checklist ?? '') ?>
  <?php if ($erro_carga !== ''): ?><?= ui_load_error($erro_carga) ?><?php endif; ?>
  <?php if ($pdo && empty($lista_categorias) && $erro_carga === ''): ?>
    <?= ui_alerts('', '', 'Nenhuma categoria ativa encontrada. Cadastre uma categoria antes de salvar a reportagem.') ?>
  <?php endif; ?>

  <?php if ($status_atual_bd === 'rascunho' && !empty($noticia['ajustes_solicitados'])): ?>
    <div class="alert alert--warn" role="status"><?= ui_icon('alert') ?><div class="alert__text"><strong>O orientador pediu ajustes.</strong> Leia as notas na aba “Notas e histórico”, corrija o texto e envie novamente para revisão. <button type="button" class="btn btn--sm" style="margin-left:8px" onclick="abrirAbaNotas()">Ver comentários</button></div></div>
  <?php endif; ?>
  <div id="ed-lock-banner" class="alert alert--warn" role="alert" style="display:none"><?= ui_icon('alert') ?><div class="alert__text" id="ed-lock-text"></div></div>
  <div id="ed-restore-banner" class="alert alert--info" role="status" style="display:none"><?= ui_icon('info') ?><div class="alert__text" id="ed-restore-text"></div><button type="button" class="btn btn--sm btn--primary" id="ed-restore-yes">Restaurar</button> <button type="button" class="btn btn--sm" id="ed-restore-no">Descartar</button></div>

  <div id="box-avisos-pendencias" class="editorial-warnings-bar" hidden>
    <span style="font-weight:700">Pendências obrigatórias:</span>
    <span id="pendencias-lista" style="display:inline-flex;gap:6px;flex-wrap:wrap"></span>
  </div>

  <div class="ed-shell" id="editor-main-layout">

    <!-- Folha de redação central -->
    <div class="ed-main">
      <?php $workflow_steps = ['rascunho'=>'Rascunho','revisao'=>'Revisão do orientador','ajustes'=>'Ajustes solicitados','aprovado'=>'Aprovado','publicado'=>'Publicado']; $workflow_current = $status_atual_bd === 'arquivado' ? 'rascunho' : ($status_atual_bd === 'agendado' ? 'aprovado' : $status_atual_bd); if ($status_atual_bd === 'rascunho' && !empty($noticia['ajustes_solicitados'])) { $workflow_current = 'ajustes'; } $workflow_index = array_search($workflow_current, array_keys($workflow_steps), true); if ($workflow_index === false) $workflow_index = 0; ?>
      <ol class="ed-workflow" aria-label="Etapa editorial atual">
        <?php $i=0; foreach ($workflow_steps as $key=>$label): ?><li class="<?= $i < $workflow_index ? 'is-done' : ($i === $workflow_index ? 'is-current' : '') ?>"><span><?= $i+1 ?></span><small><?= e($label) ?></small></li><?php $i++; endforeach; ?>
      </ol>
      <div class="paper">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:8px">
          <div class="paper__eyebrow" id="eyebrow-categoria" style="margin-bottom:0"><?= e(mb_strtoupper((string)$noticia['categoria_nome'])) ?></div>
          <button type="button" id="btn-gerar-reportagem-ia" class="btn btn--sm" onclick="abrirModalGerarReportagem()">
            <?= ui_icon('pen', 'ic--sm') ?>
            <span>Gerar reportagem com IA</span>
          </button>
        </div>

        <!-- Título e sugestões inline -->
        <textarea name="titulo" rows="1" placeholder="Título da reportagem" required data-autogrow class="paper__title" aria-label="Título"><?= e($noticia['titulo']) ?></textarea>
        <div class="ai-inline-actions">
          <button type="button" class="ai-chip-btn" onclick="sugerirInline('titulo', 'melhorar', this)">Melhorar título</button>
          <button type="button" class="ai-chip-btn" onclick="sugerirInline('titulo', 'alternativas', this)">Sugerir títulos</button>
        </div>
        <div id="ai-inline-titulo" class="ai-inline-box" style="display:none"></div>

        <!-- Subtítulo e sugestões inline -->
        <textarea name="subtitulo" rows="1" placeholder="Subtítulo ou resumo da reportagem" data-autogrow class="paper__sub" aria-label="Subtítulo"><?= e($noticia['subtitulo']) ?></textarea>
        <div class="ai-inline-actions">
          <button type="button" class="ai-chip-btn" onclick="sugerirInline('subtitulo', 'melhorar', this)">Ajustar subtítulo</button>
          <button type="button" class="ai-chip-btn" onclick="sugerirInline('subtitulo', 'alternativas', this)">Sugerir subtítulos</button>
        </div>
        <div id="ai-inline-subtitulo" class="ai-inline-box" style="display:none"></div>

        <div class="paper__byline">
          <span class="avatar avatar--sm avatar--soft" id="byline-avatar"><?= e(ui_initials($noticia['autor_nome'] ?: '·')) ?></span>
          <span>Por <strong id="byline-nome"><?= e($noticia['autor_nome'] ?: 'autor não definido') ?></strong></span>
          <span aria-hidden="true">·</span>
          <span><span id="byline-leitura"><?= e((string)$noticia['tempo_leitura']) ?></span> min de leitura</span>
        </div>

        <div class="rte" role="toolbar" aria-label="Formatação do texto">
          <button type="button" class="icon-btn icon-btn--sm" onclick="execCmd('formatBlock', '<p>')" title="Parágrafo" aria-label="Parágrafo"><?= ui_icon('pilcrow') ?></button>
          <button type="button" class="icon-btn icon-btn--sm" onclick="execCmd('formatBlock', '<h2>')" title="Intertítulo H2" aria-label="Intertítulo H2"><?= ui_icon('heading') ?></button>
          <button type="button" class="icon-btn icon-btn--sm" onclick="execCmd('formatBlock', '<h3>')" title="Subtítulo H3" aria-label="Subtítulo H3"><strong>H3</strong></button>
          <span class="rte__sep"></span>
          <button type="button" class="icon-btn icon-btn--sm" onclick="execCmd('bold')" title="Negrito (Ctrl+B)" aria-label="Negrito"><?= ui_icon('bold') ?></button>
          <button type="button" class="icon-btn icon-btn--sm" onclick="execCmd('italic')" title="Itálico (Ctrl+I)" aria-label="Itálico"><?= ui_icon('italic') ?></button>
          <button type="button" class="icon-btn icon-btn--sm" onclick="insertLinkPrompt()" title="Inserir Link (Ctrl+L)" aria-label="Inserir link"><?= ui_icon('link') ?></button>
          <button type="button" class="icon-btn icon-btn--sm" onclick="execCmd('unlink')" title="Remover Link" aria-label="Remover link"><?= ui_icon('x', 'ic--sm') ?></button>
          <span class="rte__sep"></span>
          <button type="button" class="icon-btn icon-btn--sm" onclick="execCmd('insertUnorderedList')" title="Lista com Marcadores" aria-label="Lista"><?= ui_icon('list') ?></button>
          <button type="button" class="icon-btn icon-btn--sm" onclick="execCmd('insertOrderedList')" title="Lista Numerada" aria-label="Lista numerada">1.</button>
          <button type="button" class="icon-btn icon-btn--sm" onclick="execCmd('formatBlock', '<blockquote>')" title="Citação Editorial" aria-label="Citação"><?= ui_icon('quote') ?></button>
          <span class="rte__sep"></span>
          <button type="button" class="icon-btn icon-btn--sm" onclick="openMediaModalForBody()" title="Inserir mídia da Biblioteca" aria-label="Mídia da biblioteca"><?= ui_icon('image') ?></button>
          <span class="rte__sep"></span>
          <button type="button" class="icon-btn icon-btn--sm" onclick="execCmd('undo')" title="Desfazer (Ctrl+Z)" aria-label="Desfazer"><?= ui_icon('arrow-l', 'ic--sm') ?></button>
          <span class="rte__sep"></span>
          <button type="button" class="ai-chip-btn" onclick="sugerirInline('corpo', 'gramatica', this)" title="Corrigir ortografia e gramática">Corrigir texto</button>
          <button type="button" class="ai-chip-btn" onclick="sugerirInline('corpo', 'melhorar', this)" title="Aprimorar clareza e escrita">Aprimorar escrita</button>
          <button type="button" class="ai-chip-btn" onclick="revisarEditorialIA(this)" title="Receber feedback editorial da IA">Revisar com IA</button>
        </div>
        <div id="ai-inline-corpo" class="ai-inline-box" style="display:none"></div>

        <!-- Área do Editor Visual (contenteditable) -->
        <div class="wysiwyg-wrapper">
          <div id="wysiwyg-editor" class="wysiwyg-content" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Corpo da matéria"><?= sanitize_html_content($noticia['conteudo']) ?></div>
          <textarea name="conteudo" id="corpo-materia-html" style="display:none" class="textarea editor-body" aria-label="HTML da matéria"><?= e($noticia['conteudo']) ?></textarea>

          <div class="wysiwyg-footer">
            <div class="wysiwyg-counters">
              <span>Digite <code>/</code> para inserir blocos</span>
            </div>
            <div>
              <button type="button" id="btn-toggle-html" class="wysiwyg-mode-btn" onclick="toggleHtmlMode()">Ver Código HTML</button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Painel de Preview ao Vivo -->
    <div class="preview-pane" id="painel-preview" style="display:none">
      <div class="preview-pane__bar">
        <div class="preview-view-tabs" role="tablist">
          <button type="button" class="preview-tab-btn is-active" id="tab-view-materia" onclick="setPreviewView('materia')">Matéria</button>
          <button type="button" class="preview-tab-btn" id="tab-view-card-home" onclick="setPreviewView('card_home')">Capa</button>
          <button type="button" class="preview-tab-btn" id="tab-view-card-cat" onclick="setPreviewView('card_categoria')">Editoria</button>
        </div>
        <div class="preview-device-tabs" role="group" aria-label="Dispositivo">
          <button type="button" class="preview-tab-btn is-active" id="btn-dev-desktop" onclick="setPreviewDevice('desktop')">Computador</button>
          <button type="button" class="preview-tab-btn" id="btn-dev-tablet" onclick="setPreviewDevice('tablet')">Tablet</button>
          <button type="button" class="preview-tab-btn" id="btn-dev-mobile" onclick="setPreviewDevice('mobile')">Celular</button>
        </div>
      </div>
      <div class="preview-pane__body">
        <div class="preview-viewport-wrap device--desktop" id="preview-viewport-wrap">
          <iframe id="iframe-live-preview" name="iframe-live-preview" class="preview-iframe" title="Pré-visualização da matéria"></iframe>
        </div>
      </div>
    </div>

    <!-- Lateral em 6 Abas -->
    <aside class="ed-drawer" id="painel-lateral-editor" aria-label="Configurações da reportagem">
      <div class="ed-drawer__head">
        <span class="ed-drawer__title">Configurações</span>
        <button type="button" class="icon-btn icon-btn--sm" id="btn-close-drawer" aria-label="Fechar painel"><?= ui_icon('x', 'ic--sm') ?></button>
      </div>

      <div class="ed-tabs" role="tablist" aria-label="Seções do painel">
        <button type="button" class="ed-tab" role="tab" id="ed-tab-publicar" aria-selected="true" aria-controls="ed-panel-publicar">Publicar</button>
        <button type="button" class="ed-tab" role="tab" id="ed-tab-conteudo" aria-selected="false" aria-controls="ed-panel-conteudo" tabindex="-1">Conteúdo</button>
        <button type="button" class="ed-tab" role="tab" id="ed-tab-midia" aria-selected="false" aria-controls="ed-panel-midia" tabindex="-1">Mídia</button>
        <button type="button" class="ed-tab" role="tab" id="ed-tab-seo" aria-selected="false" aria-controls="ed-panel-seo" tabindex="-1">SEO</button>
        <button type="button" class="ed-tab" role="tab" id="ed-tab-qualidade" aria-selected="false" aria-controls="ed-panel-qualidade" tabindex="-1">Qualidade</button>
        <button type="button" class="ed-tab" role="tab" id="ed-tab-notas" aria-selected="false" aria-controls="ed-panel-notas" tabindex="-1">Notas e histórico <span id="ed-tab-notas-badge" class="badge badge--warn" style="display:<?= $notas_abertas > 0 ? 'inline-flex' : 'none' ?>;margin-left:4px;font-size:10px;padding:1px 5px"><?= (int)$notas_abertas ?></span></button>
      </div>

      <div class="ed-drawer__body">

        <!-- ABA 1: PUBLICAR -->
        <div class="ed-tabpanel" role="tabpanel" id="ed-panel-publicar" aria-labelledby="ed-tab-publicar">
          <div class="ed-check-box">
            <div class="ed-check-box__head">
              <span>Checklist de publicação</span>
              <span id="checklist-resumo" class="badge">0/0</span>
            </div>
            <div class="ed-progress" aria-hidden="true"><div class="ed-progress__bar" id="checklist-progress-bar" style="width:0%"></div></div>
            <ul id="checklist-lista-obrig" class="ed-check-list"></ul>
            <details class="ed-check-more">
              <summary>Itens recomendados (<span id="checklist-rec-count">0</span>)</summary>
              <ul id="checklist-lista-rec" class="ed-check-list" style="margin-top:6px"></ul>
            </details>
            <span class="hint"><?= farol_checklist_bloqueia() ? 'Itens obrigatórios bloqueiam aprovar, agendar e publicar.' : 'Itens obrigatórios exibem apenas aviso.' ?></span>
          </div>

          <div class="field">
            <label class="label" for="campo-status">Status Editorial</label>
            <select name="status" id="campo-status" class="select" onchange="toggleAgendamentoField()">
              <option value="rascunho" <?= ($noticia['status'] === 'rascunho') ? 'selected' : '' ?>>Rascunho</option>
              <option value="revisao" <?= ($noticia['status'] === 'revisao') ? 'selected' : '' ?>>Em Revisão</option>
              <option value="aprovado" <?= ($noticia['status'] === 'aprovado') ? 'selected' : '' ?>>Aprovado</option>
              <option value="agendado" <?= ($noticia['status'] === 'agendado') ? 'selected' : '' ?>>Agendado</option>
              <option value="publicado" <?= ($noticia['status'] === 'publicado') ? 'selected' : '' ?>>Publicado</option>
              <option value="arquivado" <?= ($noticia['status'] === 'arquivado') ? 'selected' : '' ?>>Arquivado</option>
            </select>
          </div>

          <div class="field" id="wrap-agendamento" style="<?= ($noticia['status'] === 'agendado') ? '' : 'display:none' ?>">
            <label class="label" for="campo-agendado-para">Data e Hora de Publicação</label>
            <input type="datetime-local" name="agendado_para" id="campo-agendado-para" value="<?= !empty($noticia['agendado_para']) ? date('Y-m-d\TH:i', strtotime($noticia['agendado_para'])) : '' ?>" class="input">
            <span class="hint">Publicação automática na data programada.</span>
          </div>

          <div class="field">
            <label class="label" for="campo-edicao">Edição Vinculada</label>
            <select name="edicao_id" id="campo-edicao" class="select">
              <option value="">Publicação isolada</option>
              <?php foreach ($lista_edicoes as $ed): ?>
                <option value="<?= (int)$ed['id'] ?>" <?= ((int)$ed['id'] === (int)($noticia['edicao_id'] ?? 0)) ? 'selected' : '' ?>>
                  Edição Nº <?= (int)$ed['numero'] ?> — <?= e($ed['mes_ano']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label class="label" for="campo-leitura">Tempo de Leitura <small>(min)</small></label>
            <input type="number" name="tempo_leitura" id="campo-leitura" value="<?= e((string)$noticia['tempo_leitura']) ?>" min="1" max="60" class="input">
          </div>
        </div>

        <!-- ABA 2: CONTEÚDO -->
        <div class="ed-tabpanel" role="tabpanel" id="ed-panel-conteudo" aria-labelledby="ed-tab-conteudo" hidden>
          <div class="field">
            <label class="label" for="campo-categoria">Categoria Editorial *</label>
            <select name="categoria_id" id="campo-categoria" class="select" required>
              <?php foreach ($lista_categorias as $cat): ?>
                <option value="<?= (int)$cat['id'] ?>" <?= ((int)$cat['id'] === (int)$noticia['categoria_id']) ? 'selected' : '' ?>><?= e($cat['nome']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label class="label">Autores Discentes *</label>
            <div class="authors-multiselect-list">
              <?php foreach ($lista_autores as $aut):
                $isChecked = in_array((int)$aut['id'], (array)$noticia['autores_ids'], true);
              ?>
                <label class="author-checkbox-label">
                  <input type="checkbox" class="author-checkbox-item" name="autores_ids[]" value="<?= (int)$aut['id'] ?>" data-nome="<?= e($aut['nome']) ?>" <?= $isChecked ? 'checked' : '' ?>>
                  <span><strong><?= e($aut['nome']) ?></strong> <small class="muted">(<?= e((string)($aut['turma'] ?? $aut['cargo'] ?? '')) ?>)</small></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="field">
            <label class="label" for="campo-orientador">Professor Orientador</label>
            <input type="text" name="professor_orientador" id="campo-orientador" value="<?= e((string)$noticia['professor_orientador']) ?>" placeholder="Ex: Prof. Hamilton Queiroz" class="input">
          </div>

          <div class="field">
            <label class="label" for="campo-chapeu">Chapéu Editorial</label>
            <input type="text" name="chapeu" id="campo-chapeu" value="<?= e((string)($noticia['chapeu'] ?? '')) ?>" placeholder="Ex: PREMIAÇÃO NACIONAL" class="input">
          </div>

          <div class="field">
            <label class="label" for="campo-citacao">Citação em Destaque</label>
            <textarea name="citacao_destaque" id="campo-citacao" rows="2" placeholder="Frase marcante da matéria..." class="textarea"><?= e((string)($noticia['citacao_destaque'] ?? '')) ?></textarea>
          </div>

          <div class="field">
            <label class="label" for="campo-citacao-autor">Autor da Citação</label>
            <input type="text" name="citacao_autor" id="campo-citacao-autor" value="<?= e((string)($noticia['citacao_autor'] ?? '')) ?>" placeholder="Ex: Beatriz Vasconcelos, 3º Ano" class="input">
          </div>

          <!-- Fontes consultadas (banco de fontes) -->
          <div class="field" id="bloco-fontes">
            <input type="hidden" name="fontes_form" value="1">
            <div class="row row--between" style="margin-bottom:6px">
              <label class="label" for="fontes-busca" style="margin:0">Fontes consultadas</label>
              <span id="fontes-contador" class="badge">0</span>
            </div>
            <?php if (empty($fontes_lista)): ?>
              <p class="muted text-sm" style="margin:0">Nenhuma fonte cadastrada. <a href="<?= BASE_URL ?>/admin/fontes.php" target="_blank" rel="noopener" class="link">Cadastrar fontes <?= ui_icon('external', 'ic--sm') ?></a></p>
            <?php else: ?>
              <input type="search" id="fontes-busca" class="input input--sm" placeholder="Buscar entrevistado ou instituição…" autocomplete="off" style="margin-bottom:6px">
              <div class="authors-multiselect-list" style="max-height:180px;overflow-y:auto">
                <?php foreach ($fontes_lista as $fo):
                  $foMarcada = in_array((int)$fo['id'], (array)$noticia['fontes_ids'], true);
                  $foBusca = mb_strtolower(trim($fo['nome'] . ' ' . ($fo['funcao'] ?? '') . ' ' . ($fo['instituicao'] ?? '')), 'UTF-8');
                  $foDetalhe = trim((string)($fo['funcao'] ?? '') . (!empty($fo['instituicao']) ? ' · ' . $fo['instituicao'] : ''), ' ·');
                ?>
                  <label class="author-checkbox-label fonte-item" data-busca="<?= e($foBusca) ?>">
                    <input type="checkbox" name="fontes_ids[]" value="<?= (int)$fo['id'] ?>" <?= $foMarcada ? 'checked' : '' ?>>
                    <span>
                      <strong><?= e($fo['nome']) ?></strong>
                      <?php if ($foDetalhe !== ''): ?><small class="muted">(<?= e($foDetalhe) ?>)</small><?php endif; ?>
                      <?php if (!empty($fo['menor_de_idade'])): ?><span class="badge badge--warn" style="height:16px;padding:0 5px;font-size:10px" title="Menor de idade: confirme a autorização">Menor</span><?php endif; ?>
                    </span>
                  </label>
                <?php endforeach; ?>
              </div>
              <span class="hint">Registre quem foi ouvido. Gerencie o cadastro em <a href="<?= BASE_URL ?>/admin/fontes.php" target="_blank" rel="noopener" class="link">Fontes</a>.</span>
            <?php endif; ?>
          </div>
        </div>

        <!-- ABA 3: MÍDIA -->
        <div class="ed-tabpanel" role="tabpanel" id="ed-panel-midia" aria-labelledby="ed-tab-midia" hidden>
          <div class="cover-box">
            <img src="<?= BASE_URL ?>/<?= e((string)$noticia['imagem_capa']) ?>" alt="Pré-visualização da capa" id="preview-capa" <?= empty($noticia['imagem_capa']) ? 'hidden' : '' ?>>
            <div class="cover-box__empty" id="capa-vazia" <?= !empty($noticia['imagem_capa']) ? 'hidden' : '' ?>>Sem imagem de capa</div>
            <input type="text" name="imagem_capa" id="campo-capa" value="<?= e((string)$noticia['imagem_capa']) ?>" placeholder="Caminho ou URL da imagem…" class="input" aria-label="Caminho da imagem de capa">
          </div>
          <div class="row row--wrap" style="gap:8px">
            <button type="button" class="btn btn--sm" onclick="openMediaModalForCover()"><?= ui_icon('image', 'ic--sm') ?> Selecionar da biblioteca</button>
            <a href="<?= BASE_URL ?>/admin/media.php" target="_blank" rel="noopener" class="link text-sm">Biblioteca <?= ui_icon('external', 'ic--sm') ?></a>
          </div>
          <div class="field">
            <label class="label" for="campo-legenda-capa">Legenda da Foto de Capa</label>
            <textarea name="legenda_capa" id="campo-legenda-capa" rows="2" placeholder="Descreva o que acontece na fotografia..." class="textarea"><?= e((string)($noticia['legenda_capa'] ?? '')) ?></textarea>
          </div>
          <div class="field">
            <label class="label">Ponto focal da capa</label>
            <input type="hidden" name="capa_foco" id="campo-capa-foco" value="<?= e((string)($noticia['capa_foco'] ?? '50% 50%')) ?>">
            <div class="row" style="gap:8px;align-items:center">
              <button type="button" class="btn btn--sm" onclick="abrirModalFocoCapa()">Ajustar ponto focal</button>
              <span id="foco-resumo" class="muted text-sm"><?= e((string)($noticia['capa_foco'] ?? '50% 50%')) ?></span>
            </div>
          </div>
          <div class="field">
            <label class="label" for="campo-credito-foto">Crédito Fotográfico</label>
            <input type="text" name="credito_foto" id="campo-credito-foto" value="<?= e((string)($noticia['credito_foto'] ?? '')) ?>" placeholder="Ex: Foto: Marina Costa / O Farol" class="input">
          </div>
          <button type="button" class="btn btn--sm" onclick="assistenteApuracaoIA('acessibilidade_midia', this)">Sugerir descrição acessível da capa</button>
          <div id="ai-apuracao-resultado" aria-live="polite" class="ai-inline-box" style="display:none;margin-top:8px"></div>
        </div>

        <!-- ABA 4: SEO -->
        <div class="ed-tabpanel" role="tabpanel" id="ed-panel-seo" aria-labelledby="ed-tab-seo" hidden>
          <div class="field">
            <label class="label" for="campo-meta-desc">Meta Description <small>(<span id="char-count-meta">0</span> / 155)</small></label>
            <textarea name="meta_description" id="campo-meta-desc" rows="3" maxlength="180" placeholder="Resumo para buscadores..." class="textarea"><?= e((string)($noticia['meta_description'] ?? '')) ?></textarea>
            <div class="ai-inline-actions"><button type="button" class="ai-chip-btn" onclick="sugerirMetaIA('meta_desc', this)">Sugerir descrição</button></div>
            <div id="ai-inline-meta_desc" class="ai-inline-box" style="display:none"></div>
          </div>
          <div class="field">
            <label class="label" for="campo-meta-keywords">Palavras-chave</label>
            <input type="text" name="meta_keywords" id="campo-meta-keywords" value="<?= e((string)($noticia['meta_keywords'] ?? '')) ?>" placeholder="robótica, sesc, senac, ciência" class="input">
            <div class="ai-inline-actions"><button type="button" class="ai-chip-btn" onclick="sugerirMetaIA('keywords', this)">Sugerir palavras-chave</button></div>
            <div id="ai-inline-keywords" class="ai-inline-box" style="display:none"></div>
          </div>
          <div>
            <span class="label" style="display:block;margin-bottom:6px">Pré-visualização no Google</span>
            <div class="seo-google-snippet">
              <div class="seo-google-url"><?= BASE_URL ?>/noticia/<span id="seo-preview-slug"><?= e((string)$noticia['slug']) ?></span></div>
              <div class="seo-google-title" id="seo-preview-title"><?= e($noticia['titulo'] ?: 'Título da reportagem') ?> — O FAROL</div>
              <div class="seo-google-desc" id="seo-preview-desc"><?= e($noticia['meta_description'] ?: ($noticia['subtitulo'] ?: 'Leia a cobertura completa no jornal escolar O Farol.')) ?></div>
            </div>
          </div>

          <details class="ed-advanced">
            <summary>Avançado (URL e Capa)</summary>
            <div class="ed-advanced__body">
              <div class="field">
                <label class="label" for="campo-slug">Slug da URL</label>
                <input type="text" name="slug" id="campo-slug" value="<?= e((string)$noticia['slug']) ?>" placeholder="gerado a partir do título" class="input mono">
                <div id="slug-feedback" style="font-size:11.5px"></div>
                <span class="hint">/noticia/<span id="slug-preview"><?= e((string)$noticia['slug']) ?></span></span>
                <?php if ($id > 0 && $noticia['status'] === 'publicado'): ?>
                  <div id="slug-change-warning" style="display:none;padding:8px;background:var(--warn-bg);border:1px solid var(--warn-line);border-radius:4px;font-size:11.5px;color:var(--warn)">
                    Esta matéria já foi publicada. Alterar o slug pode quebrar links anteriores.
                  </div>
                <?php endif; ?>
              </div>

              <div class="field">
                <label class="label" for="campo-posicao-home">Posição na Capa</label>
                <select name="posicao_homepage" id="campo-posicao-home" class="select" onchange="checkHomepagePositionConflict()">
                  <option value="nenhuma" <?= ($noticia['posicao_homepage'] === 'nenhuma') ? 'selected' : '' ?>>Nenhuma (Fluxo normal)</option>
                  <option value="manchete_hero" <?= ($noticia['posicao_homepage'] === 'manchete_hero') ? 'selected' : '' ?>>Manchete Principal</option>
                  <option value="ciencia_tecnica" <?= ($noticia['posicao_homepage'] === 'ciencia_tecnica') ? 'selected' : '' ?>>Ciência &amp; Prática Técnica</option>
                  <option value="jogos_esportes" <?= ($noticia['posicao_homepage'] === 'jogos_esportes') ? 'selected' : '' ?>>Jogos Escolares</option>
                  <option value="cultura_empreendedorismo" <?= ($noticia['posicao_homepage'] === 'cultura_empreendedorismo') ? 'selected' : '' ?>>Cultura &amp; Empreendedorismo</option>
                  <option value="coluna_opiniao" <?= ($noticia['posicao_homepage'] === 'coluna_opiniao') ? 'selected' : '' ?>>Coluna de Opinião</option>
                </select>
              </div>
              <div id="box-conflito-posicao" style="display:none;padding:8px;background:var(--bad-bg);border:1px solid var(--bad-line);border-radius:4px;font-size:11.5px;color:var(--bad)">
                Posição ocupada por <em id="titulo-materia-substituida"></em>. Ao publicar, será substituída.
              </div>
              <div class="field">
                <label class="label" for="campo-ordem-home">Ordem na Home</label>
                <input type="number" name="ordem_home" id="campo-ordem-home" value="<?= (int)($noticia['ordem_home'] ?? 0) ?>" class="input">
              </div>
            </div>
          </details>
        </div>

        <!-- ABA 5: QUALIDADE -->
        <div class="ed-tabpanel" role="tabpanel" id="ed-panel-qualidade" aria-labelledby="ed-tab-qualidade" hidden>
          <div style="display:flex;flex-wrap:wrap;gap:6px">
            <button type="button" class="btn btn--sm" id="btn-rev-regras">Revisar (regras)</button>
            <button type="button" class="btn btn--sm" id="btn-rev-ia">Revisar com IA</button>
            <button type="button" class="btn btn--sm" id="btn-originalidade">Originalidade</button>
            <button type="button" class="btn btn--sm" onclick="assistenteApuracaoIA('checagem_fontes', this)">Checar fontes</button>
            <button type="button" class="btn btn--sm" onclick="assistenteApuracaoIA('roteiro_entrevista', this)">Roteiro de entrevista</button>
          </div>
          <fieldset class="ed-fact-check">
            <legend>Checagem de fatos</legend>
            <label><input type="checkbox" data-fact-check="fontes"> Fontes entrevistadas confirmadas</label>
            <label><input type="checkbox" data-fact-check="citacoes"> Declarações e citações revisadas</label>
            <label><input type="checkbox" data-fact-check="ortografia"> Ortografia e gramática conferidas</label>
            <label><input type="checkbox" data-fact-check="direitos"> Imagens possuem autorização de uso</label>
            <label><input type="checkbox" data-fact-check="creditos"> Legenda e crédito completos</label>
          </fieldset>
          <div id="qual-resultado" aria-live="polite" style="font-size:12.5px;display:grid;gap:8px"></div>
          <div style="border-top:1px solid var(--line);padding-top:12px">
            <div class="strong text-sm" style="margin-bottom:6px">Acessibilidade do texto</div>
            <ul id="a11y-lista" style="margin:0;padding-left:16px;font-size:12.5px;display:grid;gap:3px"></ul>
          </div>
        </div>

        <!-- ABA 6: NOTAS E HISTÓRICO -->
        <div class="ed-tabpanel" role="tabpanel" id="ed-panel-notas" aria-labelledby="ed-tab-notas" hidden>
          <?php if ($id > 0): ?>
            <div>
              <div class="row row--between" style="margin-bottom:8px">
                <span class="strong text-sm">Comentários Pedagógicos do Orientador</span>
                <span id="notas-count-badge" class="badge badge--brand" style="display:none">0</span>
              </div>
              <div id="lista-notas-editoriais" style="max-height:300px;overflow-y:auto;display:flex;flex-direction:column;gap:8px;margin-bottom:10px;padding-right:2px">
                <span class="muted text-sm">Carregando notas...</span>
              </div>
              <div class="field" style="margin-bottom:8px">
                <textarea id="novo-texto-nota" rows="2" placeholder="Orientação para a equipe..." class="textarea" style="font-size:12.5px"></textarea>
              </div>
              <button type="button" class="btn btn--sm btn--primary" onclick="adicionarNotaEditorial()"><?= ui_icon('plus', 'ic--sm') ?> Adicionar nota</button>
            </div>

            <div style="border-top:1px solid var(--line);padding-top:12px">
              <a href="<?= BASE_URL ?>/admin/history.php?id=<?= $id ?>" class="btn btn--sm btn--block"><?= ui_icon('history', 'ic--sm') ?> Ver histórico de versões</a>
            </div>

            <?php if (($noticia['status'] ?? '') === 'publicado' && can('correcoes.publicar')): ?>
              <div style="border-top:1px solid var(--line);padding-top:12px;display:grid;gap:8px">
                <span class="strong text-sm">Correções públicas</span>
                <select id="corr-tipo" class="select select--sm" aria-label="Tipo"><option value="correcao">Correção</option><option value="atualizacao">Atualização</option></select>
                <textarea id="corr-texto" rows="2" class="textarea" maxlength="1000" placeholder="Descreva a correção ou atualização..."></textarea>
                <button type="button" class="btn btn--sm btn--primary" id="btn-corr-add">Publicar registro</button>
                <ul id="corr-lista" style="list-style:none;margin:4px 0 0;padding:0;display:grid;gap:6px;font-size:12px"></ul>
              </div>
            <?php endif; ?>
          <?php else: ?>
            <p class="muted text-sm">Salve a reportagem como rascunho para habilitar notas editoriais e histórico de versões.</p>
          <?php endif; ?>
        </div>

      </div>
    </aside>

  </div>

  <!-- Rodapé fixo com métricas em tempo real -->
  <footer class="ed-statusbar" aria-label="Métricas do texto">
    <div class="ed-statusbar__metrics">
      <span><strong id="contador-palavras">0</strong> palavras</span>
      <span>·</span>
      <span><strong id="contador-caracteres">0</strong> caracteres</span>
      <span>·</span>
      <span><strong id="sugestao-leitura">1</strong> min leitura</span>
      <span>·</span>
      <span>Legibilidade: <strong id="ed-flesch-label">—</strong></span>
    </div>
    <div class="ed-statusbar__tools">
      <button type="button" class="btn btn--ghost btn--sm" id="btn-open-cmdk" title="Paleta de comandos (Ctrl+K)">Comandos <span class="kbd" style="position:static;margin-left:4px">Ctrl+K</span></button>
      <button type="button" class="icon-btn icon-btn--sm" id="btn-open-help" aria-label="Atalhos de teclado" title="Atalhos (?)">?</button>
    </div>
  </footer>
</form>
<?= ui_form_acao_post() ?>

<!-- Barra flutuante de seleção -->
<div id="ed-float-bar" class="ed-float-bar" role="toolbar" aria-label="Formatação rápida">
  <button type="button" data-fcmd="bold" title="Negrito"><strong>B</strong></button>
  <button type="button" data-fcmd="italic" title="Itálico"><em>I</em></button>
  <button type="button" data-fcmd="link" title="Link">🔗</button>
  <button type="button" data-fcmd="h2" title="Intertítulo H2">H2</button>
  <button type="button" data-fcmd="quote" title="Citação">“”</button>
  <button type="button" data-fcmd="mentor" title="Mentor jornalístico">✨</button>
</div>

<!-- Menu "/" para blocos -->
<div id="ed-slash-menu" class="ed-slash-menu" role="menu" aria-label="Inserir bloco">
  <button type="button" class="ed-slash-item" data-slash="p"><span>Parágrafo</span><small>Texto</small></button>
  <button type="button" class="ed-slash-item" data-slash="h2"><span>Intertítulo H2</span><small>Seção</small></button>
  <button type="button" class="ed-slash-item" data-slash="h3"><span>Subtítulo H3</span><small>Subseção</small></button>
  <button type="button" class="ed-slash-item" data-slash="ul"><span>Lista com marcadores</span><small>Lista</small></button>
  <button type="button" class="ed-slash-item" data-slash="quote"><span>Citação editorial</span><small>Destaque</small></button>
  <button type="button" class="ed-slash-item" data-slash="servico"><span>Box de serviço</span><small>Quando e onde</small></button>
  <button type="button" class="ed-slash-item" data-slash="img"><span>Imagem da biblioteca</span><small>Mídia</small></button>
</div>

<!-- Popover de correção inline -->
<div id="ed-issue-popover" class="ed-issue-popover" role="dialog" aria-label="Sugestão de revisão">
  <div class="row row--between">
    <span class="badge badge--warn" id="ed-issue-type">Revisão</span>
    <button type="button" class="icon-btn icon-btn--sm" id="ed-issue-close" aria-label="Fechar"><?= ui_icon('x', 'ic--sm') ?></button>
  </div>
  <div id="ed-issue-motivo" class="muted" style="font-size:12px"></div>
  <div id="ed-issue-sugestao" class="strong" style="font-size:12.5px"></div>
  <button type="button" class="btn btn--sm btn--primary" id="ed-issue-apply">Aplicar sugestão</button>
</div>

<!-- Modal: Paleta de comandos (Ctrl+K) -->
<div id="modal-cmdk" class="modal" role="dialog" aria-modal="true" aria-label="Paleta de comandos">
  <div class="modal__panel modal__panel--sm">
    <div class="modal__head" style="padding:12px 16px">
      <input type="search" id="ed-cmdk-input" class="input input--sm" placeholder="Digite um comando…" aria-label="Buscar comando" style="border:0;box-shadow:none;padding-left:0">
      <button type="button" class="icon-btn icon-btn--sm" data-modal-close aria-label="Fechar"><?= ui_icon('x', 'ic--sm') ?></button>
    </div>
    <div class="modal__body" style="padding:8px">
      <div class="ed-cmdk-list" id="ed-cmdk-list"></div>
    </div>
  </div>
</div>

<!-- Modal: Confirmação de Publicação (Pré-voo) -->
<div id="modal-confirmar-publicacao" class="modal" role="dialog" aria-modal="true" aria-labelledby="titulo-preflight">
  <div class="modal__panel">
    <div class="modal__head">
      <h3 class="modal__title" id="titulo-preflight">Revisar antes de publicar</h3>
      <button type="button" class="icon-btn icon-btn--sm" data-modal-close aria-label="Fechar"><?= ui_icon('x') ?></button>
    </div>
    <div class="modal__body">
      <div class="ed-preflight">
        <img id="pf-capa-img" src="" alt="" class="ed-preflight__cover" hidden>
        <div id="pf-titulo" class="ed-preflight__title"></div>
        <dl class="kv">
          <div><span>Categoria</span><span class="strong" id="pf-categoria">—</span></div>
          <div><span>Autores</span><span class="strong" id="pf-autores">—</span></div>
          <div><span>Orientador</span><span class="strong" id="pf-orientador">—</span></div>
          <div><span>Edição</span><span class="strong" id="pf-edicao">—</span></div>
          <div><span>Status atual</span><span class="strong" id="pf-status">—</span></div>
        </dl>
        <div id="pf-alertas" class="alert alert--warn" style="margin-bottom:0;display:none">
          <?= ui_icon('alert') ?>
          <div class="alert__text" id="pf-alertas-txt"></div>
        </div>
      </div>
    </div>
    <div class="modal__foot">
      <button type="button" class="btn" data-modal-close>Voltar e revisar</button>
      <button type="button" class="btn btn--primary" id="btn-confirmar-publicar">Confirmar e publicar</button>
    </div>
  </div>
</div>

<!-- Modal: Ajuda de atalhos (?) -->
<div id="modal-ed-help" class="modal" role="dialog" aria-modal="true" aria-labelledby="titulo-ed-help">
  <div class="modal__panel modal__panel--sm">
    <div class="modal__head">
      <h3 class="modal__title" id="titulo-ed-help">Atalhos do editor</h3>
      <button type="button" class="icon-btn icon-btn--sm" data-modal-close aria-label="Fechar"><?= ui_icon('x', 'ic--sm') ?></button>
    </div>
    <div class="modal__body">
      <dl class="kv">
        <div><span>Paleta de comandos</span><span class="ed-cmdk-kbd">Ctrl / Cmd + K</span></div>
        <div><span>Salvar rascunho rápido</span><span class="ed-cmdk-kbd">Ctrl / Cmd + S</span></div>
        <div><span>Alternar painel lateral</span><span class="ed-cmdk-kbd">Ctrl / Cmd + .</span></div>
        <div><span>Alternar pré-visualização</span><span class="ed-cmdk-kbd">Ctrl / Cmd + P</span></div>
        <div><span>Negrito / Itálico</span><span class="ed-cmdk-kbd">Ctrl + B / I</span></div>
        <div><span>Inserir bloco no texto</span><span class="ed-cmdk-kbd">/</span></div>
      </dl>
    </div>
  </div>
</div>

<!-- Modal: Inserção de mídia da biblioteca -->
<div id="modal-inserir-midia" class="modal" role="dialog" aria-modal="true" aria-labelledby="titulo-inserir-midia">
  <div class="modal__panel" style="max-width:680px">
    <div class="modal__head">
      <h3 class="modal__title" id="titulo-inserir-midia">Biblioteca de Mídia — Selecionar mídia</h3>
      <button type="button" class="icon-btn icon-btn--sm" data-modal-close aria-label="Fechar"><?= ui_icon('x') ?></button>
    </div>
    <div class="modal__body stack stack--sm">
      <div style="max-height:240px;overflow-y:auto;display:grid;grid-template-columns:repeat(auto-fill, minmax(110px, 1fr));gap:8px;padding:4px">
        <?php foreach ($lista_midias as $m): ?>
          <button type="button" class="media-item" onclick="selectMediaForModal(<?= e((string)json_encode($m)) ?>)" style="cursor:pointer">
            <?php if (str_starts_with((string)($m['tipo_mime'] ?? ''), 'video/')): ?>
              <video class="media-item__img" style="aspect-ratio:1;object-fit:cover;background:#111" muted preload="metadata" aria-label="<?= e($m['nome_arquivo']) ?>"><source src="<?= BASE_URL ?>/<?= e($m['caminho']) ?>" type="<?= e($m['tipo_mime']) ?>"></video>
            <?php else: ?>
              <img src="<?= BASE_URL ?>/<?= e($m['caminho']) ?>" alt="<?= e($m['alt_text'] ?? '') ?>" class="media-item__img" style="aspect-ratio:1;object-fit:cover">
            <?php endif; ?>
            <div class="media-item__name truncate-1"><?= e($m['nome_arquivo']) ?></div>
          </button>
        <?php endforeach; ?>
      </div>

      <div class="card" style="padding:14px;background:var(--surface-2);border:1px solid var(--line)">
        <input type="hidden" id="modal-midia-caminho">
        <input type="hidden" id="modal-midia-contexto" value="body"> <!-- 'body' ou 'capa' -->

        <div class="field">
          <label class="label" for="modal-midia-alt">Descrição da mídia * <small>(obrigatória para acessibilidade)</small></label>
          <input type="text" id="modal-midia-alt" class="input" placeholder="Descreva a imagem ou o vídeo para leitores de tela..." required>
        </div>
        <div id="modal-midia-fields-extras">
          <div class="field">
            <label class="label" for="modal-midia-legenda">Legenda da mídia *</label>
            <input type="text" id="modal-midia-legenda" class="input" placeholder="Legenda explicativa que acompanha a imagem na matéria..." required>
          </div>
          <div class="field">
            <label class="label" for="modal-midia-credito">Crédito Fotográfico *</label>
            <input type="text" id="modal-midia-credito" class="input" placeholder="Ex: Foto: Marina Prado / Sesc-Senac" required>
          </div>
        </div>
      </div>
    </div>
    <div class="modal__foot">
      <button type="button" class="btn" data-modal-close>Cancelar</button>
      <button type="button" class="btn btn--primary" id="btn-confirmar-inserir-midia" onclick="confirmMediaInsertion()">Inserir mídia</button>
    </div>
  </div>
</div>

<script>
(function () {
  var base = '<?= BASE_URL ?>';
  var csrf = '<?= csrf_token() ?>';
  var form = document.getElementById('form-editor');
  var wysiwyg = document.getElementById('wysiwyg-editor');
  var htmlTextarea = document.getElementById('corpo-materia-html');
  var shell = document.getElementById('editor-main-layout');
  var isHtmlView = false;
  var iframe = document.getElementById('iframe-live-preview');
  var currentView = 'materia';
  var currentDevice = 'desktop';
  var currentMode = 'edit';
  var debounceTimer = null;
  var savedRange = null;

  /* ---- 1. Modo foco e lateral em abas (localStorage + teclado) ---- */
  var btnToggleDrawer = document.getElementById('btn-toggle-drawer');
  var btnCloseDrawer = document.getElementById('btn-close-drawer');
  var btnToggleZen = document.getElementById('btn-toggle-zen');

  if (btnToggleZen) {
    btnToggleZen.addEventListener('click', function () {
      var zen = document.body.classList.toggle('ed-zen');
      btnToggleZen.setAttribute('aria-pressed', zen ? 'true' : 'false');
    });
  }

  function setDrawerOpen(open) {
    if (!shell) return;
    shell.classList.toggle('is-drawer-open', open);
    if (btnToggleDrawer) btnToggleDrawer.setAttribute('aria-expanded', open ? 'true' : 'false');
    try { localStorage.setItem('farol_ed_drawer', open ? '1' : '0'); } catch (e) {}
  }

  if (btnToggleDrawer) {
    btnToggleDrawer.addEventListener('click', function () {
      setDrawerOpen(!shell.classList.contains('is-drawer-open'));
    });
  }
  if (btnCloseDrawer) {
    btnCloseDrawer.addEventListener('click', function () { setDrawerOpen(false); });
  }
  try {
    if (localStorage.getItem('farol_ed_drawer') === '1') setDrawerOpen(true);
  } catch (e) {}

  var tabs = Array.prototype.slice.call(document.querySelectorAll('.ed-tab[role="tab"]'));
  function activateTab(tab) {
    tabs.forEach(function (t) {
      var sel = (t === tab);
      t.setAttribute('aria-selected', sel ? 'true' : 'false');
      t.setAttribute('tabindex', sel ? '0' : '-1');
      var panel = document.getElementById(t.getAttribute('aria-controls'));
      if (panel) panel.hidden = !sel;
    });
  }
  tabs.forEach(function (tab, idx) {
    tab.addEventListener('click', function () { activateTab(tab); });
    tab.addEventListener('keydown', function (e) {
      var next = null;
      if (e.key === 'ArrowRight') next = tabs[(idx + 1) % tabs.length];
      else if (e.key === 'ArrowLeft') next = tabs[(idx - 1 + tabs.length) % tabs.length];
      else if (e.key === 'Home') next = tabs[0];
      else if (e.key === 'End') next = tabs[tabs.length - 1];
      if (next) { e.preventDefault(); activateTab(next); next.focus(); }
    });
  });

  window.openDrawerTab = function (tabId) {
    setDrawerOpen(true);
    var t = document.getElementById(tabId);
    if (t) { activateTab(t); t.focus(); }
  };

  /* ---- 2. Sincronização WYSIWYG <-> HTML (limpando marcações de revisão) ---- */
  function getCleanWysiwygHtml() {
    if (!wysiwyg) return '';
    var clone = wysiwyg.cloneNode(true);
    clone.querySelectorAll('.ed-issue-mark').forEach(function (m) {
      m.replaceWith(document.createTextNode(m.textContent));
    });
    return clone.innerHTML;
  }

  function syncWysiwygToTextarea() {
    if (!isHtmlView && wysiwyg && htmlTextarea) {
      htmlTextarea.value = getCleanWysiwygHtml();
    }
  }

  function syncTextareaToWysiwyg() {
    if (isHtmlView && wysiwyg && htmlTextarea) {
      wysiwyg.innerHTML = htmlTextarea.value;
    }
  }

  window.toggleHtmlMode = function () {
    isHtmlView = !isHtmlView;
    var btn = document.getElementById('btn-toggle-html');
    if (isHtmlView) {
      syncWysiwygToTextarea();
      wysiwyg.style.display = 'none';
      htmlTextarea.style.display = 'block';
      if (btn) btn.textContent = 'Voltar para Editor Visual';
    } else {
      syncTextareaToWysiwyg();
      htmlTextarea.style.display = 'none';
      wysiwyg.style.display = 'block';
      if (btn) btn.textContent = 'Ver Código HTML';
    }
    updateWordCount();
    triggerPreviewUpdate(true);
  };

  window.execCmd = function (cmd, val) {
    if (isHtmlView) return;
    wysiwyg.focus();
    document.execCommand(cmd, false, val || null);
    syncWysiwygToTextarea();
    updateWordCount();
    triggerPreviewUpdate(false);
  };

  wysiwyg.addEventListener('keydown', function (e) {
    if (e.ctrlKey || e.metaKey) {
      if (e.key === 'b' || e.key === 'B') { e.preventDefault(); execCmd('bold'); }
      else if (e.key === 'i' || e.key === 'I') { e.preventDefault(); execCmd('italic'); }
      else if (e.key === 'l' || e.key === 'L') { e.preventDefault(); insertLinkPrompt(); }
    }
  });

  wysiwyg.addEventListener('paste', function (e) {
    e.preventDefault();
    var text = (e.clipboardData || window.clipboardData).getData('text/html') || (e.clipboardData || window.clipboardData).getData('text/plain');
    if (text) {
      var temp = document.createElement('div');
      temp.innerHTML = text;
      temp.querySelectorAll('style, script, meta, link').forEach(function (el) { el.remove(); });
      temp.querySelectorAll('*').forEach(function (el) {
        el.removeAttribute('style'); el.removeAttribute('class'); el.removeAttribute('lang');
      });
      document.execCommand('insertHTML', false, temp.innerHTML.replace(/<!--[\s\S]*?-->/g, ''));
      syncWysiwygToTextarea();
      updateWordCount();
      triggerPreviewUpdate(false);
    }
  });

  window.insertLinkPrompt = function () {
    if (isHtmlView) return;
    var url = window.prompt('Digite a URL do link (ex: https://...):');
    if (url) {
      url = url.trim();
      if (!/^https?:\/\//i.test(url) && !/^mailto:/i.test(url) && !url.startsWith('/')) url = 'https://' + url;
      execCmd('createLink', url);
    }
  };

  /* ---- 3. Contagem de palavras, tempo de leitura e Flesch em tempo real ---- */
  function countSyllablesPt(word) {
    var w = word.toLowerCase().replace(/[^a-záéíóúâêôãõàüç]/g, '');
    if (!w) return 0;
    var m = w.match(/[aeiouáéíóúâêôãõàü]+/g);
    return m ? Math.max(1, m.length) : 1;
  }

  function calcFleschLabel(text, wordCount) {
    if (wordCount < 15) return '—';
    var sentences = text.split(/[.!?]+/).filter(function (s) { return s.trim().length > 0; }).length || 1;
    var words = text.trim().split(/\s+/).filter(Boolean);
    var syllables = 0;
    words.forEach(function (w) { syllables += countSyllablesPt(w); });
    var flesch = Math.round(248.835 - 1.015 * (wordCount / sentences) - 84.6 * (syllables / wordCount));
    if (flesch >= 75) return 'Muito fácil (' + flesch + ')';
    if (flesch >= 55) return 'Adequada (' + flesch + ')';
    if (flesch >= 35) return 'Média (' + flesch + ')';
    return 'Complexa (' + flesch + ')';
  }

  function updateWordCount() {
    var text = wysiwyg.innerText || wysiwyg.textContent || '';
    var words = text.trim().split(/\s+/).filter(function (w) { return w.length > 0; });
    var wordCount = words.length;
    var charCount = text.length;

    var cw = document.getElementById('contador-palavras');
    var cc = document.getElementById('contador-caracteres');
    var cl = document.getElementById('sugestao-leitura');
    var cf = document.getElementById('ed-flesch-label');
    if (cw) cw.textContent = wordCount;
    if (cc) cc.textContent = charCount;
    if (cf) cf.textContent = calcFleschLabel(text, wordCount);

    var readingTime = Math.max(1, Math.ceil(wordCount / 200));
    if (cl) cl.textContent = readingTime;

    var campoLeitura = document.getElementById('campo-leitura');
    var bylineLeitura = document.getElementById('byline-leitura');
    if (campoLeitura && (!campoLeitura.value || campoLeitura.dataset.userEdited !== 'true')) {
      campoLeitura.value = readingTime;
      if (bylineLeitura) bylineLeitura.textContent = readingTime;
    }
  }

  document.getElementById('campo-leitura')?.addEventListener('input', function () {
    this.dataset.userEdited = 'true';
    var byline = document.getElementById('byline-leitura');
    if (byline) byline.textContent = this.value || '1';
  });

  wysiwyg.addEventListener('input', function () {
    syncWysiwygToTextarea();
    updateWordCount();
    triggerPreviewUpdate(false);
  });
  htmlTextarea.addEventListener('input', function () {
    syncTextareaToWysiwyg();
    updateWordCount();
    triggerPreviewUpdate(false);
  });

  /* ---- 4. Barra flutuante de seleção & menu "/" ---- */
  var floatBar = document.getElementById('ed-float-bar');
  if (floatBar) floatBar.addEventListener('click', function (event) {
    var mentor = event.target.closest('[data-fcmd="mentor"]');
    if (!mentor) return;
    event.preventDefault();
    if (typeof window.abrirModalGerarReportagem === 'function') window.abrirModalGerarReportagem();
  });
  var slashMenu = document.getElementById('ed-slash-menu');

  function positionFloatBar() {
    if (!floatBar || isHtmlView) return;
    var sel = window.getSelection();
    if (!sel || sel.isCollapsed || !sel.rangeCount || !wysiwyg.contains(sel.anchorNode)) {
      floatBar.classList.remove('is-open');
      return;
    }
    var rect = sel.getRangeAt(0).getBoundingClientRect();
    if (!rect.width && !rect.height) { floatBar.classList.remove('is-open'); return; }
    floatBar.style.left = Math.max(12, Math.min(window.innerWidth - 190, rect.left + rect.width / 2 - 85)) + 'px';
    floatBar.style.top = Math.max(12, rect.top - 42) + 'px';
    floatBar.classList.add('is-open');
  }

  document.addEventListener('selectionchange', function () {
    if (document.activeElement === wysiwyg) positionFloatBar();
    else if (floatBar) floatBar.classList.remove('is-open');
  });

  if (floatBar) {
    floatBar.addEventListener('mousedown', function (e) { e.preventDefault(); });
    floatBar.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-fcmd]');
      if (!btn) return;
      var cmd = btn.getAttribute('data-fcmd');
      if (cmd === 'bold') execCmd('bold');
      else if (cmd === 'italic') execCmd('italic');
      else if (cmd === 'link') insertLinkPrompt();
      else if (cmd === 'h2') execCmd('formatBlock', '<h2>');
      else if (cmd === 'quote') execCmd('formatBlock', '<blockquote>');
      floatBar.classList.remove('is-open');
    });
  }

  var slashItems = slashMenu ? Array.prototype.slice.call(slashMenu.querySelectorAll('.ed-slash-item')) : [];
  var slashIndex = 0, slashQ = null;
  function normSlash(t) { return String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }

  function slashQuery() {
    var sel = window.getSelection();
    if (!sel || !sel.rangeCount || !sel.isCollapsed) return null;
    var node = sel.anchorNode;
    if (!node || node.nodeType !== 3 || !wysiwyg.contains(node)) return null;
    var antes = node.textContent.slice(0, sel.anchorOffset);
    var m = antes.match(/(?:^|\s)\/([A-Za-zÀ-ú0-9]{0,15})$/);
    return m ? m[1] : null;
  }
  function slashVisible() { return slashItems.filter(function (i) { return i.style.display !== 'none'; }); }
  function slashHighlight() {
    var vis = slashVisible();
    slashItems.forEach(function (i) { i.style.background = ''; });
    if (vis.length) {
      slashIndex = Math.max(0, Math.min(slashIndex, vis.length - 1));
      vis[slashIndex].style.background = 'var(--surface-2)';
    }
  }
  function closeSlashMenu() { if (slashMenu) slashMenu.classList.remove('is-open'); slashQ = null; }
  function removeSlashText() {
    var sel = window.getSelection();
    if (!sel || !sel.rangeCount) return;
    var node = sel.anchorNode, off = sel.anchorOffset;
    if (!node || node.nodeType !== 3) return;
    var m = node.textContent.slice(0, off).match(/\/[A-Za-zÀ-ú0-9]{0,15}$/);
    if (!m) return;
    var start = off - m[0].length;
    node.textContent = node.textContent.slice(0, start) + node.textContent.slice(off);
    var r = document.createRange(); r.setStart(node, start); r.collapse(true);
    sel.removeAllRanges(); sel.addRange(r);
  }
  function escolherSlash(tipo) {
    removeSlashText();
    closeSlashMenu();
    if (tipo === 'p') execCmd('formatBlock', '<p>');
    else if (tipo === 'h2') execCmd('formatBlock', '<h2>');
    else if (tipo === 'h3') execCmd('formatBlock', '<h3>');
    else if (tipo === 'ul') execCmd('insertUnorderedList');
    else if (tipo === 'quote') execCmd('formatBlock', '<blockquote>');
    else if (tipo === 'img') openMediaModalForBody();
    else if (tipo === 'servico') {
      execCmd('insertHTML', '<p><strong>Serviço</strong></p><ul><li><strong>O quê:</strong> </li><li><strong>Quando:</strong> </li><li><strong>Onde:</strong> </li><li><strong>Horário:</strong> </li><li><strong>Valor ou inscrição:</strong> </li></ul><p><br></p>');
    }
  }

  wysiwyg.addEventListener('keydown', function (e) {
    if (!slashMenu || !slashMenu.classList.contains('is-open')) return;
    var vis = slashVisible();
    if (e.key === 'ArrowDown') { e.preventDefault(); slashIndex = (slashIndex + 1) % Math.max(1, vis.length); slashHighlight(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); slashIndex = (slashIndex - 1 + vis.length) % Math.max(1, vis.length); slashHighlight(); }
    else if (e.key === 'Enter' || e.key === 'Tab') {
      if (vis.length) { e.preventDefault(); escolherSlash(vis[Math.min(slashIndex, vis.length - 1)].getAttribute('data-slash')); }
    } else if (e.key === 'Escape') { closeSlashMenu(); }
  });

  wysiwyg.addEventListener('keyup', function (e) {
    if (!slashMenu || isHtmlView) return;
    if (['ArrowDown', 'ArrowUp', 'Enter', 'Tab', 'Escape'].indexOf(e.key) !== -1) return;
    var q = slashQuery();
    if (q === null) { closeSlashMenu(); return; }
    if (q !== slashQ) { slashQ = q; slashIndex = 0; }
    var nq = normSlash(q);
    slashItems.forEach(function (i) {
      var alvo = normSlash(i.textContent + ' ' + i.getAttribute('data-slash'));
      i.style.display = (!nq || alvo.indexOf(nq) !== -1) ? '' : 'none';
    });
    if (!slashVisible().length) { closeSlashMenu(); slashQ = q; return; }
    var sel = window.getSelection();
    var rect = sel.getRangeAt(0).getBoundingClientRect();
    if (!rect || (!rect.top && !rect.bottom)) rect = sel.anchorNode.parentElement.getBoundingClientRect();
    slashMenu.style.left = Math.max(12, Math.min(window.innerWidth - 256, rect.left)) + 'px';
    slashMenu.style.top = Math.min(window.innerHeight - 260, rect.bottom + 6) + 'px';
    slashMenu.classList.add('is-open');
    slashHighlight();
  });

  if (slashMenu) {
    slashMenu.addEventListener('mousedown', function (e) { e.preventDefault(); });
    slashMenu.addEventListener('click', function (e) {
      var item = e.target.closest('[data-slash]');
      if (item) escolherSlash(item.getAttribute('data-slash'));
    });
  }

  /* ---- 5. Modal de Mídia ---- */
  var modalMidia = document.getElementById('modal-inserir-midia');
  window.openMediaModalForBody = function () {
    document.getElementById('modal-midia-contexto').value = 'body';
    document.getElementById('modal-midia-fields-extras').style.display = 'block';
    document.getElementById('modal-midia-caminho').value = '';
    document.getElementById('modal-midia-caminho').setAttribute('data-mime', '');
    document.getElementById('modal-midia-alt').value = '';
    document.getElementById('modal-midia-legenda').value = '';
    document.getElementById('modal-midia-credito').value = 'Redação O Farol';
    var sel = window.getSelection();
    if (sel.getRangeAt && sel.rangeCount) savedRange = sel.getRangeAt(0);
    if (modalMidia) modalMidia.classList.add('is-open');
  };

  window.openMediaModalForCover = function () {
    document.getElementById('modal-midia-contexto').value = 'capa';
    document.getElementById('modal-midia-fields-extras').style.display = 'none';
    document.getElementById('modal-midia-caminho').value = '';
    document.getElementById('modal-midia-caminho').setAttribute('data-mime', '');
    document.getElementById('modal-midia-alt').value = '';
    if (modalMidia) modalMidia.classList.add('is-open');
  };

  window.selectMediaForModal = function (media) {
    if (document.getElementById('modal-midia-contexto').value === 'capa' && (media.tipo_mime || '').indexOf('video/') === 0) {
      farolToast.aviso('Vídeos só podem ser inseridos no corpo da matéria, não como imagem de capa.');
      return;
    }
    document.getElementById('modal-midia-caminho').value = media.caminho;
    document.getElementById('modal-midia-caminho').setAttribute('data-mime', media.tipo_mime || '');
    document.getElementById('modal-midia-alt').value = media.alt_text || media.nome_arquivo || '';
    document.getElementById('modal-midia-legenda').value = media.legenda || '';
    document.getElementById('modal-midia-credito').value = media.credito || 'Redação O Farol';
  };

  window.confirmMediaInsertion = function () {
    var caminho = document.getElementById('modal-midia-caminho').value;
    var tipoMime = document.getElementById('modal-midia-caminho').getAttribute('data-mime') || '';
    var alt = document.getElementById('modal-midia-alt').value.trim();
    var legenda = document.getElementById('modal-midia-legenda').value.trim();
    var credito = document.getElementById('modal-midia-credito').value.trim();
    var contexto = document.getElementById('modal-midia-contexto').value;

    if (!caminho) { alert('Selecione uma mídia na lista acima.'); return; }
    if (!alt) { alert('A descrição da mídia é obrigatória para acessibilidade.'); return; }

    if (contexto === 'capa') {
      var campoCapa = document.getElementById('campo-capa');
      if (campoCapa) { campoCapa.value = caminho; campoCapa.dispatchEvent(new Event('input', { bubbles: true })); }
      modalMidia.classList.remove('is-open');
      return;
    }

    if (!legenda) { alert('A legenda da mídia é obrigatória para matérias editoriais.'); return; }
    var mediaUrl = (caminho.startsWith('http://') || caminho.startsWith('https://')) ? caminho : base + '/' + caminho.replace(/^\/+/, '');
    var textoSeguro = function (texto) { return texto.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); };
    var figuraLegenda = '<figcaption>' + textoSeguro(legenda) + (credito ? ' <span class="credito">(' + textoSeguro(credito) + ')</span>' : '') + '</figcaption>';
    var figureHtml;
    if (tipoMime.indexOf('video/') === 0) {
      figureHtml = '<figure class="editorial-body-figure editorial-body-video"><video controls preload="metadata" aria-label="' + textoSeguro(alt) + '"><source src="' + textoSeguro(mediaUrl) + '" type="' + textoSeguro(tipoMime) + '">Seu navegador não suporta a reprodução deste vídeo.</video>' + figuraLegenda + '</figure><p></p>';
    } else {
      figureHtml = '<figure class="editorial-body-figure"><img src="' + textoSeguro(mediaUrl) + '" alt="' + textoSeguro(alt) + '">' + figuraLegenda + '</figure><p></p>';
    }

    wysiwyg.focus();
    if (savedRange) {
      var sel = window.getSelection();
      sel.removeAllRanges();
      sel.addRange(savedRange);
    }
    document.execCommand('insertHTML', false, figureHtml);
    syncWysiwygToTextarea();
    updateWordCount();
    triggerPreviewUpdate(true);
    modalMidia.classList.remove('is-open');
  };

  /* ---- 6. Modos de Exibição e Preview ao Vivo ---- */
  window.setEditorMode = function (mode) {
    currentMode = mode;
    var edMain = document.querySelector('.ed-main');
    var prevPane = document.getElementById('painel-preview');
    var btnEdit = document.getElementById('btn-mode-edit');
    var btnSplit = document.getElementById('btn-mode-split');
    var btnPrev = document.getElementById('btn-mode-preview');

    [btnEdit, btnSplit, btnPrev].forEach(function (b) { b?.classList.remove('is-active'); });
    shell.classList.remove('is-split', 'is-preview-only');

    if (mode === 'split') {
      btnSplit?.classList.add('is-active');
      if (edMain) edMain.style.display = '';
      if (prevPane) prevPane.style.display = 'flex';
      shell.classList.add('is-split');
      triggerPreviewUpdate(true);
    } else if (mode === 'preview') {
      btnPrev?.classList.add('is-active');
      if (edMain) edMain.style.display = 'none';
      if (prevPane) prevPane.style.display = 'flex';
      shell.classList.add('is-preview-only');
      triggerPreviewUpdate(true);
    } else {
      btnEdit?.classList.add('is-active');
      if (edMain) edMain.style.display = '';
      if (prevPane) prevPane.style.display = 'none';
    }
  };

  window.setPreviewView = function (v) {
    currentView = v;
    ['tab-view-materia', 'tab-view-card-home', 'tab-view-card-cat'].forEach(function (id) {
      document.getElementById(id)?.classList.remove('is-active');
    });
    if (v === 'materia') document.getElementById('tab-view-materia')?.classList.add('is-active');
    if (v === 'card_home') document.getElementById('tab-view-card-home')?.classList.add('is-active');
    if (v === 'card_categoria') document.getElementById('tab-view-card-cat')?.classList.add('is-active');
    triggerPreviewUpdate(true);
  };

  window.setPreviewDevice = function (d) {
    currentDevice = d;
    var wrap = document.getElementById('preview-viewport-wrap');
    ['btn-dev-desktop', 'btn-dev-tablet', 'btn-dev-mobile'].forEach(function (id) {
      document.getElementById(id)?.classList.remove('is-active');
    });
    if (d === 'desktop') { document.getElementById('btn-dev-desktop')?.classList.add('is-active'); if (wrap) wrap.className = 'preview-viewport-wrap device--desktop'; }
    if (d === 'tablet') { document.getElementById('btn-dev-tablet')?.classList.add('is-active'); if (wrap) wrap.className = 'preview-viewport-wrap device--tablet'; }
    if (d === 'mobile') { document.getElementById('btn-dev-mobile')?.classList.add('is-active'); if (wrap) wrap.className = 'preview-viewport-wrap device--mobile'; }
  };

  function triggerPreviewUpdate(immediate) {
    if (currentMode === 'edit') return;
    clearTimeout(debounceTimer);
    if (immediate) updateLivePreview();
    else debounceTimer = setTimeout(updateLivePreview, 600);
    checkEditorialWarnings();
  }

  function updateLivePreview() {
    syncWysiwygToTextarea();
    var fd = new FormData(form);
    fd.set('view_mode', currentView);
    var prevScroll = 0;
    try { if (iframe && iframe.contentWindow) prevScroll = iframe.contentWindow.scrollY || 0; } catch (e) {}

    fetch(base + '/admin/preview.php', { method: 'POST', body: fd })
      .then(function (res) { return res.text(); })
      .then(function (html) {
        if (iframe) {
          iframe.srcdoc = html;
          iframe.onload = function () {
            try { if (iframe.contentWindow && prevScroll > 0) iframe.contentWindow.scrollTo(0, prevScroll); } catch (e) {}
          };
        }
      })
      .catch(function (err) { console.error('Erro no live preview:', err); });
  }

  /* ---- 7. Checklist de Publicação ---- */
  var CHECK_NOTAS_ABERTAS = <?= (int)$notas_abertas ?>;
  var CHECK_BLOQUEIA = <?= farol_checklist_bloqueia() ? 'true' : 'false' ?>;
  var CHECK_PODE_FORCAR = <?= can('checklist.ignorar') ? 'true' : 'false' ?>;
  var checklistBloqueios = [];
  var originalidadeMax = null;

  function corpoAtual() {
    return wysiwyg ? getCleanWysiwygHtml() : ((form.querySelector('[name="conteudo"]') || {}).value || '');
  }

  function analisarAcessibilidade(html) {
    var d = document.createElement('div');
    d.innerHTML = html || '';
    var r = { semAlt: 0, titulosOk: true, linksRuins: 0, problemas: [] };
    Array.prototype.forEach.call(d.querySelectorAll('img'), function (im) { if (!(im.getAttribute('alt') || '').trim()) r.semAlt++; });
    if (r.semAlt) r.problemas.push(r.semAlt + ' imagem(ns) sem descrição (alt).');
    var prev = 1;
    Array.prototype.some.call(d.querySelectorAll('h1,h2,h3,h4,h5,h6'), function (h) {
      var n = parseInt(h.tagName.substring(1), 10);
      if (n === 1) { r.titulosOk = false; r.problemas.push('Há título nível 1 no corpo; use h2 ou h3.'); return true; }
      if (n > prev + 1) { r.titulosOk = false; r.problemas.push('Salto na hierarquia de títulos (h' + prev + ' → h' + n + ').'); return true; }
      prev = n; return false;
    });
    var vagos = ['clique aqui', 'aqui', 'saiba mais', 'leia mais', 'link', 'veja mais', 'acesse', 'clique'];
    Array.prototype.forEach.call(d.querySelectorAll('a'), function (a) {
      var t = (a.textContent || '').trim().toLowerCase();
      var imgAlt = a.querySelector('img[alt]:not([alt=""])');
      if ((t === '' && !imgAlt) || vagos.indexOf(t) !== -1) r.linksRuins++;
    });
    if (r.linksRuins) r.problemas.push(r.linksRuins + ' link(s) com texto vago ou vazio.');
    return r;
  }

  function checklistPalavras(html) {
    var t = (html || '').replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' ').trim();
    return t === '' ? 0 : t.split(/\s+/).length;
  }

  function avaliarChecklist() {
    function val(n) { var el = form.querySelector('[name="' + n + '"]'); return el ? (el.value || '').trim() : ''; }
    var titulo = val('titulo'), capa = val('imagem_capa'), meta = val('meta_description').length;
    var corpo = corpoAtual();
    var palavras = checklistPalavras(corpo);
    var ac = analisarAcessibilidade(corpo);
    var fontesSel = form.querySelectorAll('input[name="fontes_ids[]"]:checked').length;
    var autores = form.querySelectorAll('input[name="autores_ids[]"]:checked').length;
    var temCapa = capa !== '';
    return [
      ['obrigatorio', titulo.length >= 10, 'Título com pelo menos 10 caracteres'],
      ['obrigatorio', palavras >= 50, 'Texto com pelo menos 50 palavras (' + palavras + ')'],
      ['obrigatorio', parseInt(val('categoria_id') || '0', 10) > 0, 'Categoria definida'],
      ['obrigatorio', autores >= 1, 'Pelo menos um autor discente'],
      ['obrigatorio', val('professor_orientador') !== '', 'Professor orientador informado'],
      ['obrigatorio', !temCapa || val('credito_foto') !== '', 'Crédito da foto de capa'],
      ['obrigatorio', CHECK_NOTAS_ABERTAS === 0, 'Notas editoriais resolvidas' + (CHECK_NOTAS_ABERTAS ? ' (' + CHECK_NOTAS_ABERTAS + ' em aberto)' : '')],
      ['recomendado', temCapa, 'Imagem de capa'],
      ['recomendado', !temCapa || val('legenda_capa') !== '', 'Legenda da capa'],
      ['recomendado', val('subtitulo') !== '', 'Subtítulo (linha fina)'],
      ['recomendado', titulo.length <= 110, 'Título com até 110 caracteres'],
      ['recomendado', meta >= 50 && meta <= 180, 'Meta description (50–180 carac.)'],
      ['recomendado', val('meta_keywords') !== '', 'Palavras-chave'],
      ['recomendado', fontesSel >= 1, 'Pelo menos uma fonte consultada'],
      ['recomendado', originalidadeMax == null ? null : originalidadeMax < 30, 'Texto original'],
      ['recomendado', ac.semAlt === 0, 'Imagens com texto alt'],
      ['recomendado', ac.titulosOk, 'Hierarquia de intertítulos'],
      ['recomendado', ac.linksRuins === 0, 'Links descritivos'],
      ['recomendado', form.querySelectorAll('[data-fact-check]:checked').length === form.querySelectorAll('[data-fact-check]').length, 'Checagem de fatos concluída']
    ];
  }

  function checkEditorialWarnings() {
    var itens = avaliarChecklist();
    var listaObrig = document.getElementById('checklist-lista-obrig');
    var listaRec = document.getElementById('checklist-lista-rec');
    var recCount = document.getElementById('checklist-rec-count');
    var resumo = document.getElementById('checklist-resumo');
    var box = document.getElementById('box-avisos-pendencias');
    var pend = document.getElementById('pendencias-lista');
    var ok = 0, htmlObrig = '', htmlRec = '', recPend = 0;
    checklistBloqueios = [];

    itens.forEach(function (i) {
      if (i[1] === true) ok++;
      if (i[0] === 'obrigatorio') {
        if (!i[1]) checklistBloqueios.push(i[2]);
        var cor = i[1] ? 'var(--ok)' : 'var(--bad)';
        htmlObrig += '<li style="display:flex;gap:6px;color:' + (i[1] ? 'var(--ink-2)' : cor) + '"><span style="font-weight:700;color:' + cor + '">' + (i[1] ? '✓' : '✕') + '</span><span>' + escQ(i[2]) + '</span></li>';
      } else {
        if (i[1] === false) recPend++;
        var corR = i[1] === null ? 'var(--muted)' : (i[1] ? 'var(--ok)' : 'var(--warn)');
        var mR = i[1] === null ? '–' : (i[1] ? '✓' : '!');
        htmlRec += '<li style="display:flex;gap:6px;color:' + corR + '"><span style="font-weight:700">' + mR + '</span><span>' + escQ(i[2]) + '</span></li>';
      }
    });

    if (listaObrig) listaObrig.innerHTML = htmlObrig;
    if (listaRec) listaRec.innerHTML = htmlRec;
    if (recCount) recCount.textContent = recPend + ' pendente(s)';
    if (resumo) {
      resumo.textContent = ok + '/' + itens.length;
      resumo.className = 'badge ' + (checklistBloqueios.length ? 'badge--bad' : 'badge--ok');
    }
    var pBar = document.getElementById('checklist-progress-bar');
    if (pBar) pBar.style.width = Math.round((ok / Math.max(1, itens.length)) * 100) + '%';
    var dBadge = document.getElementById('btn-drawer-badge');
    if (dBadge) {
      dBadge.textContent = checklistBloqueios.length;
      dBadge.style.display = checklistBloqueios.length > 0 ? 'inline-flex' : 'none';
    }
    if (box && pend) {
      if (checklistBloqueios.length) {
        box.style.display = 'flex';
        pend.innerHTML = checklistBloqueios.map(function (w) { return '<button type="button" class="warning-badge-pill" data-pendencia="' + escQ(w) + '">' + escQ(w) + '</button>'; }).join('');
      } else {
        box.style.display = 'none';
        pend.innerHTML = '';
      }
    }
  }

  document.getElementById('pendencias-lista').addEventListener('click', function (e) {
    var button = e.target.closest('[data-pendencia]'); if (!button) return;
    var text = button.getAttribute('data-pendencia');
    if (text.indexOf('Título') === 0) { form.querySelector('[name="titulo"]').focus(); return; }
    if (text.indexOf('Texto') === 0) { wysiwyg.focus(); return; }
    if (text.indexOf('autor discente') !== -1) { openDrawerTab('ed-tab-conteudo'); return; }
    if (text.indexOf('Professor orientador') === 0) { openDrawerTab('ed-tab-conteudo'); setTimeout(function () { document.getElementById('campo-orientador').focus(); }, 80); }
  });

  var factChecks = document.querySelectorAll('[data-fact-check]');
  var factHidden = document.getElementById('campo-checagem-fatos');
  function gravarChecagem() {
    var o = {};
    factChecks.forEach(function (i) { o[i.dataset.factCheck] = i.checked; });
    if (factHidden) factHidden.value = JSON.stringify(o);
  }
  (function () {
    var salvo = {}, vazio = !factHidden || !factHidden.value;
    try { salvo = JSON.parse(vazio ? '{}' : factHidden.value) || {}; } catch (ignore) { vazio = true; }
    factChecks.forEach(function (input) {
      var k = input.dataset.factCheck;
      if (!vazio) { input.checked = !!salvo[k]; }
      else { try { input.checked = localStorage.getItem('farol_fact_' + (<?= (int)$id ?> || 'novo') + '_' + k) === '1'; } catch (ignore) {} } // aproveita o que estava só neste navegador
    });
    gravarChecagem();
  })();
  factChecks.forEach(function (input) {
    input.addEventListener('change', function () { gravarChecagem(); checkEditorialWarnings(); });
  });

  /* ---- 8. Qualidade no texto (sublinhado inline + 1-clique) ---- */
  var CSRF_Q = <?= json_encode(csrf_token()) ?>;
  var URL_REV = <?= json_encode(BASE_URL . '/admin/api-revisao.php') ?>;
  var URL_ORIG = <?= json_encode(BASE_URL . '/admin/api-originalidade.php') ?>;
  var URL_CORR = <?= json_encode(BASE_URL . '/admin/api-correcoes.php') ?>;
  var NOTICIA_ID = <?= (int)$id ?>;
  var currentIssues = [];
  var issuePopover = document.getElementById('ed-issue-popover');
  var activeIssueMark = null;

  function escQ(t) { var d = document.createElement('div'); d.textContent = (t === null || t === undefined) ? '' : String(t); return d.innerHTML; }
  function postApi(url, dados) {
    var b = new URLSearchParams(); b.set('csrf_token', CSRF_Q);
    Object.keys(dados).forEach(function (k) { b.set(k, dados[k]); });
    return fetch(url, { method: 'POST', body: b, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  function qualMsg(html) { document.getElementById('qual-resultado').innerHTML = html; }

  function clearInlineIssues() {
    if (!wysiwyg) return;
    wysiwyg.querySelectorAll('.ed-issue-mark').forEach(function (m) {
      m.replaceWith(document.createTextNode(m.textContent));
    });
  }

  function highlightIssuesInEditor(problemas) {
    clearInlineIssues();
    if (!wysiwyg || !problemas || !problemas.length) return;
    currentIssues = problemas;
    problemas.forEach(function (p, idx) {
      if (!p.trecho || p.trecho.length < 3) return;
      var walker = document.createTreeWalker(wysiwyg, NodeFilter.SHOW_TEXT, null);
      var node;
      while ((node = walker.nextNode())) {
        if (node.parentElement && node.parentElement.classList.contains('ed-issue-mark')) continue;
        var pos = node.nodeValue.indexOf(p.trecho);
        if (pos !== -1) {
          var range = document.createRange();
          range.setStart(node, pos);
          range.setEnd(node, pos + p.trecho.length);
          var span = document.createElement('span');
          span.className = 'ed-issue-mark';
          span.setAttribute('data-issue-idx', String(idx));
          range.surroundContents(span);
          break;
        }
      }
    });
  }

  if (wysiwyg && issuePopover) {
    wysiwyg.addEventListener('click', function (e) {
      var mark = e.target.closest('.ed-issue-mark');
      if (!mark) { issuePopover.classList.remove('is-open'); return; }
      var idx = parseInt(mark.getAttribute('data-issue-idx'), 10);
      var p = currentIssues[idx];
      if (!p) return;
      activeIssueMark = mark;
      document.getElementById('ed-issue-type').textContent = p.tipo || 'Revisão';
      document.getElementById('ed-issue-motivo').textContent = p.motivo || '';
      document.getElementById('ed-issue-sugestao').textContent = p.sugestao ? ('Sugestão: ' + p.sugestao) : '';
      var applyBtn = document.getElementById('ed-issue-apply');
      applyBtn.style.display = p.sugestao ? 'inline-flex' : 'none';
      var rect = mark.getBoundingClientRect();
      issuePopover.style.left = Math.max(12, Math.min(window.innerWidth - 306, rect.left)) + 'px';
      issuePopover.style.top = Math.min(window.innerHeight - 180, rect.bottom + 6) + 'px';
      issuePopover.classList.add('is-open');
    });

    document.getElementById('ed-issue-close')?.addEventListener('click', function () {
      issuePopover.classList.remove('is-open');
    });

    document.getElementById('ed-issue-apply')?.addEventListener('click', function () {
      if (!activeIssueMark) return;
      var idx = parseInt(activeIssueMark.getAttribute('data-issue-idx'), 10);
      var p = currentIssues[idx];
      if (p && p.sugestao) {
        activeIssueMark.replaceWith(document.createTextNode(p.sugestao));
        syncWysiwygToTextarea();
        updateWordCount();
      }
      issuePopover.classList.remove('is-open');
    });
  }

  function renderProblemas(res) {
    var h = '';
    if (res.resumo) h += '<div style="padding:8px;border-radius:6px;background:var(--surface-2)">' + escQ(res.resumo) + '</div>';
    if (!res.problemas || !res.problemas.length) {
      h += '<div style="color:var(--ok)">Nenhum ponto de atenção encontrado.</div>';
    } else {
      highlightIssuesInEditor(res.problemas);
      h += '<ul style="margin:0;padding:0;list-style:none;display:grid;gap:6px">' + res.problemas.map(function (p) {
        return '<li style="border:1px solid var(--line);border-radius:6px;padding:8px"><span class="badge">' + escQ(p.tipo) + '</span> <code style="background:var(--accent-50);padding:0 3px">' + escQ(p.trecho) + '</code>' +
          (p.sugestao ? '<div>→ <strong>' + escQ(p.sugestao) + '</strong></div>' : '') + (p.motivo ? '<div class="muted">' + escQ(p.motivo) + '</div>' : '') + '</li>';
      }).join('') + '</ul>';
    }
    qualMsg(h);
  }

  function revisar(modo, btn) {
    var rot = btn.textContent; btn.disabled = true; btn.textContent = 'Analisando…';
    qualMsg('<div class="muted">Analisando o texto…</div>');
    postApi(URL_REV, { modo: modo, conteudo: corpoAtual() }).then(function (res) {
      btn.disabled = false; btn.textContent = rot;
      if (!res.ok) { qualMsg('<div style="color:var(--bad)">' + escQ(res.erro || 'Não foi possível revisar.') + '</div>'); return; }
      renderProblemas(res);
    }).catch(function () { btn.disabled = false; btn.textContent = rot; qualMsg('<div style="color:var(--bad)">Falha de conexão.</div>'); });
  }

  var bR = document.getElementById('btn-rev-regras'), bI = document.getElementById('btn-rev-ia'), bO = document.getElementById('btn-originalidade');
  if (bR) bR.addEventListener('click', function () { revisar('regras', bR); });
  if (bI) bI.addEventListener('click', function () { revisar('ia', bI); });
  if (bO) {
    bO.addEventListener('click', function () {
      var rot = bO.textContent; bO.disabled = true; bO.textContent = 'Comparando…';
      postApi(URL_ORIG, { id: NOTICIA_ID, conteudo: corpoAtual() }).then(function (res) {
        bO.disabled = false; bO.textContent = rot;
        if (!res.ok) { qualMsg('<div style="color:var(--bad)">' + escQ(res.erro || 'Não foi possível verificar.') + '</div>'); return; }
        if (res.curto) { qualMsg('<div class="muted">Texto curto demais para comparar.</div>'); return; }
        originalidadeMax = res.max; checkEditorialWarnings();
        if (!res.matches.length) { qualMsg('<div style="color:var(--ok)">Nenhum trecho relevante repetido.</div>'); return; }
        qualMsg('<ul style="margin:0;padding-left:16px;display:grid;gap:4px">' +
          res.matches.map(function (m) { return '<li><a href="' + escQ(m.url) + '" target="_blank" rel="noopener" class="link">' + escQ(m.titulo) + '</a> — <strong>' + m.pct + '%</strong></li>'; }).join('') + '</ul>');
      }).catch(function () { bO.disabled = false; bO.textContent = rot; qualMsg('<div style="color:var(--bad)">Falha de conexão.</div>'); });
    });
  }

  function atualizarA11y() {
    var l = document.getElementById('a11y-lista'); if (!l) return;
    var r = analisarAcessibilidade(corpoAtual());
    l.innerHTML = r.problemas.length ? r.problemas.map(function (p) { return '<li style="color:var(--warn)">' + escQ(p) + '</li>'; }).join('') : '<li style="color:var(--ok);list-style:none;margin-left:-16px">Nenhum problema encontrado.</li>';
  }
  if (wysiwyg) { var tA = null; wysiwyg.addEventListener('input', function () { clearTimeout(tA); tA = setTimeout(function () { atualizarA11y(); checkEditorialWarnings(); }, 700); }); }
  atualizarA11y();

  /* ---- 9. Fontes, Correções, Capa, Slug, SEO e Notas ---- */
  var fBusca = document.getElementById('fontes-busca');
  function atualizarFontes() {
    var n = document.querySelectorAll('input[name="fontes_ids[]"]:checked').length;
    var c = document.getElementById('fontes-contador'); if (c) { c.textContent = n; c.className = 'badge ' + (n ? 'badge--ok' : ''); }
    checkEditorialWarnings();
  }
  if (fBusca) {
    fBusca.addEventListener('input', function () {
      var q = fBusca.value.trim().toLowerCase();
      document.querySelectorAll('.fonte-item').forEach(function (el) { el.style.display = (!q || el.getAttribute('data-busca').indexOf(q) !== -1) ? '' : 'none'; });
    });
  }
  document.querySelectorAll('input[name="fontes_ids[]"]').forEach(function (c) { c.addEventListener('change', atualizarFontes); });
  atualizarFontes();

  var corrLista = document.getElementById('corr-lista');
  var CORR_INICIAL = <?= json_encode(array_map(static fn($c) => ['id' => (int)$c['id'], 'tipo' => $c['tipo'], 'texto' => $c['texto'], 'data' => ui_date_simple((string)$c['criado_em']), 'autor' => $c['autor'] ?: 'Redação'], $correcoes_lista), JSON_UNESCAPED_UNICODE) ?>;
  function renderCorr(itens) {
    if (!corrLista) return;
    corrLista.innerHTML = itens.length ? itens.map(function (c) {
      return '<li style="border-left:3px solid ' + (c.tipo === 'correcao' ? 'var(--bad)' : 'var(--info)') + ';padding:6px 8px;background:var(--surface-2)"><strong>' + (c.tipo === 'correcao' ? 'Correção' : 'Atualização') + '</strong> · ' + escQ(c.data) + '<div>' + escQ(c.texto) + '</div>' +
        '<button type="button" class="btn btn--sm btn--ghost" data-corr-del="' + c.id + '">Remover</button></li>';
    }).join('') : '<li class="muted">Nenhum registro público.</li>';
  }
  if (corrLista) {
    renderCorr(CORR_INICIAL);
    document.getElementById('btn-corr-add')?.addEventListener('click', function () {
      var t = document.getElementById('corr-texto');
      postApi(URL_CORR, { acao: 'adicionar', noticia_id: NOTICIA_ID, tipo: document.getElementById('corr-tipo').value, texto: t.value }).then(function (res) {
        if (!res.ok) { alert(res.erro || 'Não foi possível publicar.'); return; }
        t.value = ''; renderCorr(res.itens);
        if (window.farolToast) window.farolToast('Registro publicado na matéria.');
      });
    });
    corrLista.addEventListener('click', function (e) {
      var b = e.target.closest('[data-corr-del]'); if (!b || !confirm('Remover este registro público?')) return;
      postApi(URL_CORR, { acao: 'remover', noticia_id: NOTICIA_ID, id: b.getAttribute('data-corr-del') }).then(function (res) { if (res.ok) renderCorr(res.itens); else alert(res.erro || 'Falha ao remover.'); });
    });
  }

  var PRINCIPAL_ACAO = <?= json_encode($acao_principal_val) ?>;
  var STATUS_ORIGINAL = <?= json_encode($status_atual_bd) ?>;
  var AGENDA_ORIGINAL = <?= json_encode(!empty($noticia['agendado_para']) ? date('Y-m-d\TH:i', strtotime((string)$noticia['agendado_para'])) : '') ?>;
  var preflightConfirmed = false;
  document.getElementById('btn-confirmar-publicar')?.addEventListener('click', function () {
    preflightConfirmed = true;
    if (window.farolModal) window.farolModal.close('modal-confirmar-publicacao');
    var h = document.createElement('input'); h.type = 'hidden'; h.name = 'acao_salvar'; h.value = 'publicar';
    form.appendChild(h);
    form.submit();
  });

  form.addEventListener('submit', function (ev) {
    var sub = ev.submitter ? ev.submitter.value : '';
    // "Status editorial = Agendado" + botão principal: agenda em vez de publicar/enviar
    var stSel = document.getElementById('campo-status'), stData = document.getElementById('campo-agendado-para');
    if (sub === PRINCIPAL_ACAO && stSel && stSel.value === 'agendado' &&
        (STATUS_ORIGINAL !== 'agendado' || (stData && stData.value !== AGENDA_ORIGINAL))) {
      var ov = document.createElement('input'); ov.type = 'hidden'; ov.name = 'acao_override'; ov.value = 'agendado';
      form.appendChild(ov);
      sub = 'agendado';
    }
    if (['publicar', 'aprovado', 'agendado'].indexOf(sub) === -1) return;
    checkEditorialWarnings();

    if (sub === 'publicar' && !preflightConfirmed && window.farolModal) {
      ev.preventDefault();
      var tit = (form.querySelector('[name="titulo"]') || {}).value || 'Sem título';
      var catEl = document.getElementById('campo-categoria');
      var edEl = document.getElementById('campo-edicao');
      var stEl = document.getElementById('campo-status');
      var oriEl = document.getElementById('campo-orientador');
      var capaEl = document.getElementById('campo-capa');
      var pfImg = document.getElementById('pf-capa-img');
      var capaVal = capaEl ? capaEl.value.trim() : '';
      if (pfImg) {
        if (capaVal) { pfImg.src = /^https?:\/\//i.test(capaVal) ? capaVal : base + '/' + capaVal.replace(/^\/+/, ''); pfImg.hidden = false; }
        else { pfImg.hidden = true; }
      }
      document.getElementById('pf-titulo').textContent = tit;
      document.getElementById('pf-categoria').textContent = catEl && catEl.selectedIndex >= 0 ? catEl.options[catEl.selectedIndex].text : '—';
      document.getElementById('pf-autores').textContent = document.getElementById('byline-nome')?.textContent || '—';
      document.getElementById('pf-orientador').textContent = (oriEl && oriEl.value.trim()) ? oriEl.value.trim() : 'Não informado';
      document.getElementById('pf-edicao').textContent = edEl && edEl.selectedIndex >= 0 ? edEl.options[edEl.selectedIndex].text : '—';
      document.getElementById('pf-status').textContent = stEl && stEl.selectedIndex >= 0 ? stEl.options[stEl.selectedIndex].text : '—';
      var pfAlert = document.getElementById('pf-alertas');
      var pfAlertTxt = document.getElementById('pf-alertas-txt');
      if (pfAlert && pfAlertTxt) {
        if (checklistBloqueios.length) {
          pfAlert.style.display = 'flex';
          pfAlertTxt.textContent = 'Pendências obrigatórias: ' + checklistBloqueios.join('; ');
        } else {
          pfAlert.style.display = 'none';
        }
      }
      window.farolModal.open('modal-confirmar-publicacao');
      return;
    }

    if (!CHECK_BLOQUEIA || checklistBloqueios.length === 0) return;
    if (CHECK_PODE_FORCAR) {
      if (confirm('Há pendências obrigatórias:\n\n- ' + checklistBloqueios.join('\n- ') + '\n\nDeseja continuar mesmo assim?')) {
        document.getElementById('forcar-checklist').value = '1';
      } else { ev.preventDefault(); }
    }
  });

  ['input', 'change'].forEach(function (evt) {
    form.addEventListener(evt, function () { triggerPreviewUpdate(false); });
  });

  updateWordCount();
  checkEditorialWarnings();

  var cat = document.getElementById('campo-categoria');
  var eyebrow = document.getElementById('eyebrow-categoria');
  if (cat && eyebrow) {
    cat.addEventListener('change', function () { eyebrow.textContent = cat.options[cat.selectedIndex] ? cat.options[cat.selectedIndex].text.toUpperCase() : ''; });
    if (!eyebrow.textContent.trim() && cat.options[cat.selectedIndex]) eyebrow.textContent = cat.options[cat.selectedIndex].text.toUpperCase();
  }

  function initials(n) { var p = n.trim().split(/\s+/); return ((p[0] || '?')[0] + (p.length > 1 ? p[p.length - 1][0] : '')).toUpperCase(); }
  var authorCheckboxes = document.querySelectorAll('.author-checkbox-item');
  function updateAuthorBylineFromCheckboxes() {
    var checkedNames = [];
    authorCheckboxes.forEach(function (cb) {
      if (cb.checked) {
        var nm = cb.getAttribute('data-nome');
        if (nm) checkedNames.push(nm);
      }
    });
    var bylineNome = document.getElementById('byline-nome');
    var bylineAvatar = document.getElementById('byline-avatar');
    if (bylineNome) bylineNome.textContent = checkedNames.length > 0 ? checkedNames.join(', ') : 'autor não definido';
    if (bylineAvatar) bylineAvatar.textContent = checkedNames.length > 0 ? initials(checkedNames[0]) : '·';
  }
  authorCheckboxes.forEach(function (cb) { cb.addEventListener('change', updateAuthorBylineFromCheckboxes); });
  if (Array.from(authorCheckboxes).some(function (cb) { return cb.checked; })) updateAuthorBylineFromCheckboxes();

  var capa = document.getElementById('campo-capa'), img = document.getElementById('preview-capa'), vazio = document.getElementById('capa-vazia');
  function setCapa() {
    var v = capa.value.trim();
    if (!v) { img.hidden = true; vazio.hidden = false; return; }
    img.src = /^https?:\/\//i.test(v) ? v : base + '/' + v.replace(/^\/+/, '');
    img.hidden = false; vazio.hidden = true;
  }
  if (capa) { capa.addEventListener('input', setCapa); img.addEventListener('error', function () { img.hidden = true; vazio.hidden = false; }); }

  var slug = document.getElementById('campo-slug');
  var slugOriginal = '<?= addslashes((string)$noticia['slug']) ?>';
  var noticiaStatus = '<?= addslashes((string)$noticia['status']) ?>';
  var noticiaId = <?= (int)$id ?>;
  var slugFeedback = document.getElementById('slug-feedback');
  var slugChangeWarning = document.getElementById('slug-change-warning');
  var slugTimer = null;

  function checkSlugAvailability(val) {
    if (!slugFeedback) return;
    if (!val) { slugFeedback.innerHTML = ''; return; }
    fetch(base + '/admin/api-check-slug.php?slug=' + encodeURIComponent(val) + '&id=' + noticiaId)
      .then(function (res) { return res.json(); })
      .then(function (data) {
        slugFeedback.innerHTML = data.disponivel
          ? '<span style="color:var(--ok);font-weight:600">Slug disponível</span>'
          : '<span style="color:var(--bad);font-weight:600">Em uso por "' + escQ(data.titulo || 'outra matéria') + '"</span>';
      }).catch(function () {});
  }

  if (slug) {
    slug.addEventListener('input', function () {
      var val = slug.value.trim();
      var sp = document.getElementById('slug-preview'); if (sp) sp.textContent = val;
      var seoSlug = document.getElementById('seo-preview-slug'); if (seoSlug) seoSlug.textContent = val;
      if (slugChangeWarning && noticiaId > 0 && noticiaStatus === 'publicado') slugChangeWarning.style.display = (val !== slugOriginal) ? 'block' : 'none';
      clearTimeout(slugTimer);
      slugTimer = setTimeout(function () { checkSlugAvailability(val); }, 400);
    });
  }

  window.checkHomepagePositionConflict = function () {
    var posSelect = document.getElementById('campo-posicao-home');
    var boxConflito = document.getElementById('box-conflito-posicao');
    var elTitulo = document.getElementById('titulo-materia-substituida');
    if (!posSelect || !boxConflito) return;
    var pos = posSelect.value;
    if (pos === 'nenhuma') { boxConflito.style.display = 'none'; return; }
    fetch(base + '/admin/api-check-position.php?posicao=' + encodeURIComponent(pos) + '&id=' + noticiaId)
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data.ocupada) { boxConflito.style.display = 'block'; if (elTitulo) elTitulo.textContent = '"' + data.titulo + '"'; }
        else { boxConflito.style.display = 'none'; }
      }).catch(function () {});
  };
  checkHomepagePositionConflict();

  var metaDesc = document.getElementById('campo-meta-desc');
  var countMeta = document.getElementById('char-count-meta');
  var seoTitle = document.getElementById('seo-preview-title');
  var seoDesc = document.getElementById('seo-preview-desc');
  var campoTitulo = form.querySelector('[name=titulo]');
  var campoSubtitulo = form.querySelector('[name=subtitulo]');

  function updateSeoSnippet() {
    var tit = (campoTitulo ? campoTitulo.value.trim() : '') || 'Título da reportagem';
    var desc = (metaDesc ? metaDesc.value.trim() : '') || (campoSubtitulo ? campoSubtitulo.value.trim() : '') || 'Leia a cobertura completa no jornal escolar O Farol.';
    if (seoTitle) seoTitle.textContent = tit + ' — O FAROL';
    if (seoDesc) seoDesc.textContent = desc;
    if (countMeta && metaDesc) {
      var len = metaDesc.value.length;
      countMeta.textContent = len;
      countMeta.style.color = len > 155 ? 'var(--bad)' : 'inherit';
    }
  }
  if (metaDesc) metaDesc.addEventListener('input', updateSeoSnippet);
  if (campoTitulo) {
    campoTitulo.addEventListener('input', function () {
      updateSeoSnippet();
      if (slug && !slug.value.trim()) {
        var autoSlug = campoTitulo.value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
        slug.value = autoSlug;
        var sp = document.getElementById('slug-preview'); if (sp) sp.textContent = autoSlug;
        var seoSlug = document.getElementById('seo-preview-slug'); if (seoSlug) seoSlug.textContent = autoSlug;
        checkSlugAvailability(autoSlug);
      }
    });
  }
  if (campoSubtitulo) campoSubtitulo.addEventListener('input', updateSeoSnippet);
  updateSeoSnippet();

  window.toggleAgendamentoField = function () {
    var st = document.getElementById('campo-status');
    var wrap = document.getElementById('wrap-agendamento');
    if (st && wrap) wrap.style.display = (st.value === 'agendado') ? 'block' : 'none';
  };

  window.abrirAbaNotas = function () {
    var insp = document.querySelector('.ed-inspector');
    if (insp && insp.classList.contains('is-collapsed')) {
      var btnToggle = document.getElementById('btn-toggle-inspector');
      if (btnToggle) btnToggle.click();
    }
    var tab = document.getElementById('ed-tab-notas');
    if (tab) tab.click();
  };

  function tempoAtrasNota(dtStr) {
    if (!dtStr) return '';
    var d = new Date(String(dtStr).replace(' ', 'T'));
    if (isNaN(d.getTime())) return '';
    var diff = Math.max(0, Math.floor((Date.now() - d.getTime()) / 1000));
    if (diff < 60) return 'agora mesmo';
    var min = Math.floor(diff / 60);
    if (min < 60) return 'há ' + min + ' min';
    var hr = Math.floor(min / 60);
    if (hr < 24) return 'há ' + hr + ' h';
    var dias = Math.floor(hr / 24);
    if (dias === 1) return 'há 1 dia';
    if (dias < 30) return 'há ' + dias + ' dias';
    var meses = Math.floor(dias / 30);
    return meses === 1 ? 'há 1 mês' : 'há ' + meses + ' meses';
  }

  window.assistenteApuracaoIA = function (tipo, btn) {
    syncWysiwygToTextarea();
    var titulo = campoTitulo ? campoTitulo.value.trim() : '';
    var corpo = (wysiwyg.innerText || wysiwyg.textContent || '').trim().slice(0, 6000);
    var assunto = titulo || 'Reportagem em elaboração';
    var informacoes = corpo;
    if (tipo === 'roteiro_entrevista') {
      var fonte = window.prompt('Para quem será a entrevista? Informe nome, função ou perfil da fonte.');
      if (!fonte) return;
      informacoes = 'Fonte a entrevistar: ' + fonte + '\n\nContexto da reportagem:\n' + corpo;
    }
    if (tipo === 'acessibilidade_midia') {
      var caminhoCapa = (document.getElementById('campo-capa') || {}).value || '';
      var legendaCapa = (document.getElementById('campo-legenda-capa') || {}).value || '';
      if (!caminhoCapa && !legendaCapa) { farolToast.aviso('Selecione a capa ou informe uma legenda antes de pedir a sugestão.'); return; }
      informacoes = 'Arquivo da capa: ' + caminhoCapa + '\nLegenda atual: ' + legendaCapa + '\nCrédito: ' + ((document.getElementById('campo-credito-foto') || {}).value || '') + '\nTítulo: ' + assunto;
    }
    if (!informacoes) { farolToast.aviso('Escreva o texto ou título da reportagem antes de usar este recurso.'); return; }
    var original = btn.textContent;
    btn.disabled = true; btn.textContent = 'Analisando…';
    fetch(base + '/admin/api-ai-assistant.php', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ tipo_conteudo: tipo, modo: 'gerar', assunto: assunto, informacoes: informacoes, csrf_token: csrf })
    }).then(function (r) { return r.json(); }).then(function (res) {
      btn.disabled = false; btn.textContent = original;
      if (!res.sugestoes || !res.sugestoes.length) { farolToast.erro(res.erro || 'Não foi possível gerar sugestões.'); return; }
      var destino = tipo === 'acessibilidade_midia' ? document.getElementById('ai-apuracao-resultado') : document.getElementById('qual-resultado');
      if (!destino) return;
      destino.style.display = 'grid';
      destino.innerHTML = '<div class="strong text-sm">' + (tipo === 'checagem_fontes' ? 'Pendências de apuração sugeridas' : tipo === 'roteiro_entrevista' ? 'Roteiro de entrevista sugerido' : 'Sugestões de descrição acessível') + '</div>' + res.sugestoes.map(function (s) {
        return '<div class="card" style="padding:10px"><div>' + escQ(s.texto || '') + '</div><div class="muted text-xs" style="margin-top:4px">' + escQ(s.explicacao || '') + '</div></div>';
      }).join('');
    }).catch(function () { btn.disabled = false; btn.textContent = original; farolToast.erro('Falha de comunicação com o assistente.'); });
  };

  window.revisarEditorialIA = function (btn) {
    syncWysiwygToTextarea();
    var tit = (campoTitulo ? campoTitulo.value.trim() : '');
    var corpo = (document.getElementById('conteudo-textarea') ? document.getElementById('conteudo-textarea').value.replace(/<[^>]+>/g, ' ').trim() : '');
    if (!corpo) { farolToast.aviso('Escreva o texto da reportagem antes de pedir revisão.'); return; }
    var orig = btn.textContent;
    btn.disabled = true; btn.textContent = 'Revisando…';
    fetch(base + '/admin/api-ai-assistant.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        tipo_conteudo: 'revisao_editorial',
        modo: 'aprimorar',
        texto_existente: 'Título: ' + tit + '\n\n' + corpo.slice(0, 6000),
        csrf_token: csrf
      })
    }).then(function (r) { return r.json(); }).then(function (res) {
      btn.disabled = false; btn.textContent = orig;
      if (!res.sucesso || !res.pontos) { farolToast.erro(res.erro || 'Erro ao revisar texto.'); return; }
      farolToast.info(res.pontos.map(function (p, i) { return (i + 1) + '. ' + p; }).join('\n'), {
        titulo: 'Parecer editorial da IA',
        duracao: 12000
      });
    }).catch(function () {
      btn.disabled = false; btn.textContent = orig;
      farolToast.erro('Falha de comunicação com o assistente.');
    });
  };

  window.abrirModalFocoCapa = function () {
    var imgInp = document.getElementById('campo-imagem-capa') || document.querySelector('[name="imagem_capa"]');
    var src = imgInp ? imgInp.value.trim() : '';
    if (!src) { farolToast.aviso('Selecione uma imagem de capa primeiro.'); return; }
    if (src.indexOf('http') !== 0 && src.indexOf('/') !== 0) src = base + '/' + src;
    var focoInp = document.getElementById('campo-capa-foco');
    var cur = focoInp ? focoInp.value : '50% 50%';
    var m = document.getElementById('modal-foco-capa');
    if (!m) {
      m = document.createElement('div');
      m.id = 'modal-foco-capa';
      m.className = 'modal';
      m.innerHTML = '<div class="modal__panel" style="max-width:600px">'
        + '<div class="modal__head"><h3 class="modal__title">Ponto focal da imagem de capa</h3><button type="button" class="btn btn--sm" onclick="document.getElementById(\'modal-foco-capa\').classList.remove(\'is-open\')">×</button></div>'
        + '<div class="modal__body" style="display:grid;gap:14px">'
        + '<p class="muted text-sm" style="margin:0">Clique na imagem para definir o ponto principal (ex.: rosto) e veja abaixo como ficará nos cards da capa.</p>'
        + '<div style="display:flex;justify-content:center;background:#0f172a;border-radius:10px;border:1px solid var(--line);overflow:hidden">'
        + '<div id="foco-stage" style="position:relative;display:inline-block;cursor:crosshair;line-height:0">'
        + '<img id="foco-stage-img" src="" alt="Prévia da capa" style="max-width:100%;max-height:260px;display:block">'
        + '<span id="foco-dot" style="position:absolute;width:18px;height:18px;border-radius:50%;border:2px solid #fff;background:#e11d48;box-shadow:0 0 0 2px rgba(0,0,0,.45);transform:translate(-50%,-50%);pointer-events:none"></span>'
        + '</div></div>'
        + '<div style="display:flex;gap:6px;flex-wrap:wrap">'
        + '<button type="button" class="btn btn--sm" data-foco-p="50% 20%">Topo (rostos)</button>'
        + '<button type="button" class="btn btn--sm" data-foco-p="50% 50%">Centro</button>'
        + '<button type="button" class="btn btn--sm" data-foco-p="50% 80%">Base</button>'
        + '<button type="button" class="btn btn--sm" data-foco-p="20% 50%">Esquerda</button>'
        + '<button type="button" class="btn btn--sm" data-foco-p="80% 50%">Direita</button>'
        + '</div>'
        + '<div><div class="muted text-sm" style="margin-bottom:6px">Prévia do recorte na capa (16:9):</div>'
        + '<div style="aspect-ratio:16/9;max-width:280px;border-radius:8px;overflow:hidden;border:1px solid var(--line);background:#0f172a">'
        + '<img id="foco-preview-img" src="" alt="Recorte 16:9" style="width:100%;height:100%;object-fit:cover;display:block">'
        + '</div></div></div>'
        + '<div class="modal__foot"><button type="button" class="btn btn--primary" onclick="document.getElementById(\'modal-foco-capa\').classList.remove(\'is-open\')">Aplicar</button></div>'
        + '</div>';
      document.body.appendChild(m);
      var setFoco = function (val) {
        if (focoInp) focoInp.value = val;
        var res = document.getElementById('foco-resumo');
        if (res) res.textContent = val;
        var parts = val.split(/\s+/);
        var dot = document.getElementById('foco-dot');
        if (dot && parts.length === 2) { dot.style.left = parts[0]; dot.style.top = parts[1]; }
        var prev = document.getElementById('foco-preview-img');
        if (prev) prev.style.objectPosition = val;
      };
      m.querySelector('#foco-stage-img').addEventListener('click', function (ev) {
        var r = this.getBoundingClientRect();
        var x = Math.max(0, Math.min(100, Math.round(((ev.clientX - r.left) / r.width) * 100)));
        var y = Math.max(0, Math.min(100, Math.round(((ev.clientY - r.top) / r.height) * 100)));
        setFoco(x + '% ' + y + '%');
      });
      m.querySelectorAll('[data-foco-p]').forEach(function (b) {
        b.addEventListener('click', function () { setFoco(b.getAttribute('data-foco-p')); });
      });
    }
    m.querySelector('#foco-stage-img').src = src;
    var prev = m.querySelector('#foco-preview-img');
    if (prev) { prev.src = src; prev.style.objectPosition = cur; }
    var parts = cur.split(/\s+/);
    var dot = m.querySelector('#foco-dot');
    if (dot && parts.length === 2) { dot.style.left = parts[0]; dot.style.top = parts[1]; }
    m.classList.add('is-open');
  };

  window.inserirVideoNoEditor = function () {
    var url = window.prompt('Cole o link do vídeo (YouTube, Vimeo ou arquivo MP4/WebM):');
    if (!url) return;
    url = url.trim();
    var html = '';
    var yt = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/);
    var vm = url.match(/vimeo\.com\/(\d+)/);
    if (yt) {
      html = '<figure style="margin:18px 0"><div style="position:relative;padding-bottom:56.25%;height:0;overflow:hidden;border-radius:10px;background:#000"><iframe src="https://www.youtube.com/embed/' + yt[1] + '" style="position:absolute;top:0;left:0;width:100%;height:100%;border:0" allowfullscreen loading="lazy"></iframe></div></figure><p><br></p>';
    } else if (vm) {
      html = '<figure style="margin:18px 0"><div style="position:relative;padding-bottom:56.25%;height:0;overflow:hidden;border-radius:10px;background:#000"><iframe src="https://player.vimeo.com/video/' + vm[1] + '" style="position:absolute;top:0;left:0;width:100%;height:100%;border:0" allowfullscreen loading="lazy"></iframe></div></figure><p><br></p>';
    } else if (/^https?:\/\/.+\.(mp4|webm|ogg)(\?.*)?$/i.test(url) || /^\/.+\.(mp4|webm|ogg)(\?.*)?$/i.test(url)) {
      var safeUrl = url.replace(/"/g, '&quot;');
      html = '<figure style="margin:18px 0"><video controls preload="metadata" style="width:100%;border-radius:10px;background:#000"><source src="' + safeUrl + '"></video></figure><p><br></p>';
    } else {
      farolToast.aviso('Informe um link válido do YouTube, Vimeo ou arquivo MP4/WebM.');
      return;
    }
    var ed = document.getElementById('wysiwyg-editor');
    if (ed) {
      ed.focus();
      document.execCommand('insertHTML', false, html);
      if (typeof syncWysiwygToTextarea === 'function') syncWysiwygToTextarea();
      farolToast.sucesso('Vídeo inserido na reportagem.');
    }
  };

  window.carregarNotasEditoriais = function () {
    if (noticiaId <= 0) return;
    fetch(base + '/admin/api-notes.php?noticia_id=' + noticiaId)
      .then(function (r) { return r.json(); })
      .then(function (res) {
        var container = document.getElementById('lista-notas-editoriais');
        var badge = document.getElementById('notas-count-badge');
        var tabBadge = document.getElementById('ed-tab-notas-badge');
        if (!container || !res.sucesso) return;
        var notas = res.notas || [];
        var abertas = notas.filter(function (n) { return parseInt(n.status_resolvido, 10) !== 1; }).length;
        CHECK_NOTAS_ABERTAS = abertas;
        if (typeof atualizarChecklist === 'function') atualizarChecklist();
        if (badge) { badge.textContent = abertas > 0 ? abertas + ' pendente' + (abertas > 1 ? 's' : '') : notas.length; badge.style.display = notas.length > 0 ? 'inline-block' : 'none'; }
        if (tabBadge) { tabBadge.textContent = abertas; tabBadge.style.display = abertas > 0 ? 'inline-flex' : 'none'; }
        if (notas.length === 0) { container.innerHTML = '<span class="muted text-sm">Nenhuma nota registrada.</span>'; return; }
        container.innerHTML = notas.map(function (n) {
          var isRes = parseInt(n.status_resolvido, 10) === 1;
          var rel = tempoAtrasNota(n.criado_em);
          var dot = isRes ? '' : '<span aria-hidden="true" style="display:inline-block;width:7px;height:7px;border-radius:50%;background:var(--brand,#0e3a4b);margin-right:6px;vertical-align:middle"></span>';
          return '<div style="padding:10px 12px;border-radius:8px;background:' + (isRes ? 'var(--surface-2)' : 'var(--surface,#fff)') + ';border:1px solid var(--line);' + (isRes ? 'opacity:.78;' : 'border-left:3px solid var(--brand,#0e3a4b);box-shadow:0 1px 3px rgba(15,23,42,.06);') + 'font-size:12.5px">' +
            '<div class="row row--between" style="margin-bottom:6px;gap:8px;align-items:center">' +
              '<div style="display:flex;align-items:center;flex-wrap:wrap;gap:6px">' +
                '<strong style="color:var(--ink)">' + dot + escQ(n.autor_nome || 'Orientação') + '</strong>' +
                (rel ? '<span style="font-size:11px;color:var(--muted)">· ' + escQ(rel) + '</span>' : '') +
              '</div>' +
              '<div style="display:flex;align-items:center;gap:4px;flex-shrink:0">' +
                '<button type="button" class="btn btn--sm" style="height:24px;padding:0 8px;font-size:11px" onclick="toggleNota(' + n.id + ')">' + (isRes ? '✓ Resolvido' : 'Resolver') + '</button>' +
                '<button type="button" class="btn btn--sm" style="height:24px;width:24px;padding:0;font-size:12px;color:var(--bad)" title="Excluir comentário" aria-label="Excluir comentário" onclick="excluirNota(' + n.id + ')">×</button>' +
              '</div>' +
            '</div>' +
            '<div style="white-space:pre-wrap;line-height:1.45;' + (isRes ? 'text-decoration:line-through;color:var(--muted)' : 'color:var(--ink)') + '">' + escQ(n.texto) + '</div></div>';
        }).join('');
      }).catch(function () {});
  };

  window.adicionarNotaEditorial = function () {
    var txtEl = document.getElementById('novo-texto-nota');
    var txt = (txtEl ? txtEl.value.trim() : '');
    if (!txt || noticiaId <= 0) return;
    var fd = new FormData();
    fd.append('noticia_id', noticiaId); fd.append('action', 'add'); fd.append('texto', txt); fd.append('csrf_token', csrf);
    fetch(base + '/admin/api-notes.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
      if (res.sucesso) { txtEl.value = ''; carregarNotasEditoriais(); }
    });
  };

  window.toggleNota = function (notaId) {
    var fd = new FormData();
    fd.append('noticia_id', noticiaId); fd.append('action', 'toggle'); fd.append('nota_id', notaId); fd.append('csrf_token', csrf);
    fetch(base + '/admin/api-notes.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function () { carregarNotasEditoriais(); });
  };

  window.excluirNota = function (notaId) {
    var fd = new FormData();
    fd.append('noticia_id', noticiaId); fd.append('action', 'delete'); fd.append('nota_id', notaId); fd.append('csrf_token', csrf);
    fetch(base + '/admin/api-notes.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (res) {
      if (res.sucesso) {
        farolToast.sucesso('Comentário excluído.');
        carregarNotasEditoriais();
      } else {
        farolToast.erro(res.erro || 'Não foi possível excluir o comentário.');
      }
    }).catch(function () { farolToast.erro('Falha ao excluir comentário.'); });
  };
  carregarNotasEditoriais();

  /* ---- 10. Autosave & Heartbeat ---- */
  var autosaveLabel = document.getElementById('autosave-label');
  var autosaveDot = document.querySelector('.ed-autosave__dot');

  /* Faixa de aviso (substitui os alert() repetidos de edição simultânea) */
  function showLock(msg) {
    var b = document.getElementById('ed-lock-banner'), t = document.getElementById('ed-lock-text');
    if (!b || !t) return;
    t.textContent = msg; b.style.display = 'flex';
  }
  function hideLock() {
    var b = document.getElementById('ed-lock-banner');
    if (b) b.style.display = 'none';
  }

  function triggerAutosave(manual) {
    manual = (manual === true);
    if (currentMode === 'preview') return;
    syncWysiwygToTextarea();
    var tit = (campoTitulo ? campoTitulo.value.trim() : '');
    if (!tit) {
      if (manual && window.farolToast) window.farolToast('⚠️ Escreva o título antes de salvar.');
      return;
    }
    if (autosaveLabel) autosaveLabel.textContent = 'Salvando…';
    if (autosaveDot) autosaveDot.style.background = '#d97706';

    var fd = new FormData(form);
    fd.append('action', 'autosave'); fd.append('id', noticiaId);
    fetch(base + '/admin/api-autosave.php', { method: 'POST', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.sucesso && res.ignorado) {
          if (autosaveLabel) autosaveLabel.textContent = 'Publicada: use "Atualizar publicação"';
          if (autosaveDot) autosaveDot.style.background = '#d97706';
          if (manual && window.farolToast) window.farolToast('Matéria publicada: clique em "Atualizar publicação" para salvar.');
        } else if (res.sucesso) {
          if (autosaveLabel) autosaveLabel.textContent = 'Salvo às ' + res.salvo_em;
          if (autosaveDot) autosaveDot.style.background = '#16a34a';
          if (noticiaId === 0 && res.id) { noticiaId = res.id; form.querySelector('[name=id]').value = res.id; }
          hideLock();
          if (typeof limparRascunhoLocal === 'function') limparRascunhoLocal();
          if (manual && window.farolToast) window.farolToast('Rascunho salvo.');
        } else if (res.conflito) {
          if (autosaveLabel) autosaveLabel.textContent = 'Conflito de edição';
          if (autosaveDot) autosaveDot.style.background = '#dc2626';
          showLock('Atenção: ' + res.erro + '. Seu texto continua salvo neste navegador; combine com a pessoa antes de salvar de novo.');
        }
      })
      .catch(function () {
        if (autosaveLabel) autosaveLabel.textContent = 'Erro ao salvar';
        if (autosaveDot) autosaveDot.style.background = '#dc2626';
      });
  }

  function runHeartbeat() {
    if (noticiaId <= 0) return;
    var fd = new FormData();
    fd.append('action', 'heartbeat'); fd.append('id', noticiaId); fd.append('csrf_token', csrf);
    fetch(base + '/admin/api-autosave.php', { method: 'POST', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.bloqueado) showLock('Esta matéria está sendo editada agora por ' + res.editor_nome + '. Evite editar ao mesmo tempo para não sobrescrever o trabalho dele(a).');
        else hideLock();
      }).catch(function () {});
  }

  setInterval(triggerAutosave, 30000);
  if (noticiaId > 0) { setInterval(runHeartbeat, 20000); runHeartbeat(); }
  window.addEventListener('beforeunload', function () {
    if (noticiaId > 0) {
      var fd = new FormData();
      fd.append('action', 'release'); fd.append('id', noticiaId); fd.append('csrf_token', csrf);
      navigator.sendBeacon(base + '/admin/api-autosave.php', fd);
    }
  });

  /* ---- 11. Paleta de comandos (Ctrl+K) & Ajuda (?) ---- */
  var commands = [
    { label: 'Salvar rascunho rápido', kbd: 'Ctrl+S', run: function () { triggerAutosave(true); } },
    { label: 'Enviar para revisão', kbd: '', run: function () { var b = document.createElement('input'); b.type = 'hidden'; b.name = 'acao_salvar'; b.value = 'revisao'; form.appendChild(b); form.submit(); } },
    { label: 'Alternar pré-visualização', kbd: 'Ctrl+P', run: function () { setEditorMode(currentMode === 'edit' ? 'split' : 'edit'); } },
    { label: 'Alternar painel lateral', kbd: 'Ctrl+.', run: function () { setDrawerOpen(!shell.classList.contains('is-drawer-open')); } },
    { label: 'Ir para aba: Publicar', kbd: '', run: function () { openDrawerTab('ed-tab-publicar'); } },
    { label: 'Ir para aba: Conteúdo', kbd: '', run: function () { openDrawerTab('ed-tab-conteudo'); } },
    { label: 'Ir para aba: Mídia', kbd: '', run: function () { openDrawerTab('ed-tab-midia'); } },
    { label: 'Ir para aba: SEO', kbd: '', run: function () { openDrawerTab('ed-tab-seo'); } },
    { label: 'Ir para aba: Qualidade', kbd: '', run: function () { openDrawerTab('ed-tab-qualidade'); } },
    { label: 'Ir para aba: Notas e histórico', kbd: '', run: function () { openDrawerTab('ed-tab-notas'); } }
  ];

  var cmdkInput = document.getElementById('ed-cmdk-input');
  var cmdkList = document.getElementById('ed-cmdk-list');
  function renderCmdk(q) {
    if (!cmdkList) return;
    var term = (q || '').trim().toLowerCase();
    var filtered = commands.filter(function (c) { return !term || c.label.toLowerCase().indexOf(term) !== -1; });
    cmdkList.innerHTML = filtered.map(function (c, idx) {
      return '<button type="button" class="ed-cmdk-item" data-cmdk-idx="' + commands.indexOf(c) + '"><span>' + escQ(c.label) + '</span>' + (c.kbd ? '<span class="ed-cmdk-kbd">' + escQ(c.kbd) + '</span>' : '') + '</button>';
    }).join('');
  }
  function openCmdk() {
    renderCmdk('');
    if (window.farolModal) window.farolModal.open('modal-cmdk');
    setTimeout(function () { if (cmdkInput) { cmdkInput.value = ''; cmdkInput.focus(); } }, 40);
  }
  if (cmdkInput) cmdkInput.addEventListener('input', function () { renderCmdk(cmdkInput.value); });
  if (cmdkList) {
    cmdkList.addEventListener('click', function (e) {
      var item = e.target.closest('[data-cmdk-idx]');
      if (!item) return;
      var c = commands[parseInt(item.getAttribute('data-cmdk-idx'), 10)];
      if (window.farolModal) window.farolModal.close('modal-cmdk');
      if (c) c.run();
    });
  }

  document.getElementById('btn-open-cmdk')?.addEventListener('click', openCmdk);
  document.getElementById('btn-open-help')?.addEventListener('click', function () {
    if (window.farolModal) window.farolModal.open('modal-ed-help');
  });

  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
      e.preventDefault(); e.stopImmediatePropagation(); openCmdk(); return;
    }
    if ((e.ctrlKey || e.metaKey) && e.key === '.') {
      e.preventDefault(); setDrawerOpen(!shell.classList.contains('is-drawer-open')); return;
    }
    if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) {
      e.preventDefault(); triggerAutosave(true); return;
    }
    if ((e.ctrlKey || e.metaKey) && (e.key === 'p' || e.key === 'P')) {
      e.preventDefault(); setEditorMode(currentMode === 'edit' ? 'split' : (currentMode === 'split' ? 'preview' : 'edit')); return;
    }
    var tag = (e.target.tagName || '').toLowerCase();
    var typing = tag === 'input' || tag === 'textarea' || e.target.isContentEditable;
    if (e.key === '?' && !typing) {
      e.preventDefault();
      if (window.farolModal) window.farolModal.open('modal-ed-help');
    }
  }, true);

  /* ---- 12. Devolver para ajustes (orientador) ---- */
  var btnDevolver = document.getElementById('btn-devolver-ajustes');
  if (btnDevolver) {
    btnDevolver.addEventListener('click', function () {
      var txt = window.prompt('Descreva o que o autor precisa ajustar (ficará como nota na matéria):');
      if (txt === null) return;
      txt = txt.trim();
      if (!txt) { alert('Escreva os ajustes pedidos.'); return; }
      syncWysiwygToTextarea();
      var n = document.createElement('input'); n.type = 'hidden'; n.name = 'nota_ajustes'; n.value = txt; form.appendChild(n);
      var a = document.createElement('input'); a.type = 'hidden'; a.name = 'acao_salvar'; a.value = 'ajustes'; form.appendChild(a);
      form.submit();
    });
  }

  /* ---- 13. Rascunho local de segurança (queda de internet, aba fechada sem querer) ---- */
  var LOCAL_PREFIX = 'farol_rascunho_';
  var SAVE_OK = <?= ($mensagem !== '' && $erro === '') ? 'true' : 'false' ?>;
  function localKey() { return LOCAL_PREFIX + (noticiaId > 0 ? noticiaId : 'novo'); }
  function limparRascunhoLocal() {
    try { localStorage.removeItem(localKey()); localStorage.removeItem(LOCAL_PREFIX + 'novo'); } catch (e) {}
  }
  window.limparRascunhoLocal = limparRascunhoLocal;
  function semEspacos(t) { return String(t || '').replace(/\s+/g, ''); }

  function guardarRascunhoLocal() {
    if (isHtmlView) syncTextareaToWysiwyg();
    var d = { t: Date.now(), titulo: campoTitulo ? campoTitulo.value : '', subtitulo: campoSubtitulo ? campoSubtitulo.value : '', conteudo: corpoAtual() };
    if (!d.titulo.trim() && !(wysiwyg.textContent || '').trim()) return;
    try { localStorage.setItem(localKey(), JSON.stringify(d)); } catch (e) {}
  }
  var tLocal = null;
  form.addEventListener('input', function () { clearTimeout(tLocal); tLocal = setTimeout(guardarRascunhoLocal, 1500); });

  (function oferecerRestauracao() {
    if (SAVE_OK) { limparRascunhoLocal(); return; }
    var bruto = null, d = null;
    try { bruto = localStorage.getItem(localKey()); } catch (e) {}
    if (!bruto) return;
    try { d = JSON.parse(bruto); } catch (e) { return; }
    if (!d || !d.t || (Date.now() - d.t) > 7 * 24 * 3600 * 1000) { limparRascunhoLocal(); return; }
    var igual = semEspacos(d.titulo) === semEspacos(campoTitulo ? campoTitulo.value : '') &&
                semEspacos(d.subtitulo) === semEspacos(campoSubtitulo ? campoSubtitulo.value : '') &&
                semEspacos(d.conteudo) === semEspacos(corpoAtual());
    if (igual) return;
    var banner = document.getElementById('ed-restore-banner'), txt = document.getElementById('ed-restore-text');
    if (!banner || !txt) return;
    var quando = new Date(d.t).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
    txt.textContent = 'Encontramos um rascunho não salvo deste navegador (' + quando + '). Quer restaurar?';
    banner.style.display = 'flex';
    document.getElementById('ed-restore-yes').addEventListener('click', function () {
      if (campoTitulo) { campoTitulo.value = d.titulo || ''; campoTitulo.dispatchEvent(new Event('input', { bubbles: true })); }
      if (campoSubtitulo) { campoSubtitulo.value = d.subtitulo || ''; campoSubtitulo.dispatchEvent(new Event('input', { bubbles: true })); }
      wysiwyg.innerHTML = d.conteudo || '';
      wysiwyg.dispatchEvent(new Event('input', { bubbles: true }));
      banner.style.display = 'none';
      if (window.farolToast) window.farolToast('Rascunho local restaurado. Salve para guardar no servidor.');
    });
    document.getElementById('ed-restore-no').addEventListener('click', function () {
      limparRascunhoLocal(); banner.style.display = 'none';
    });
  })();

  form.addEventListener('submit', function () { syncWysiwygToTextarea(); });
})();
</script>

<!-- ============================================================ -->
<!-- MODAL: NOVA REPORTAGEM (GERAÇÃO EDITORIAL)                   -->
<!-- ============================================================ -->
<div id="modal-gerar-reportagem" class="modal" role="dialog" aria-modal="true" aria-labelledby="mgr-titulo">
  <div class="modal__panel ed-modal__panel">

    <!-- Cabeçalho -->
    <div class="ed-modal__head">
      <div>
        <h3 class="ed-modal__title" id="mgr-titulo">Nova reportagem</h3>
        <p class="ed-modal__subtitle">Transforme suas informações em uma matéria pronta para edição.</p>
      </div>
      <button type="button" class="icon-btn icon-btn--sm ed-modal__close" data-modal-close aria-label="Fechar">
        <?= ui_icon('x') ?>
      </button>
    </div>

    <!-- Corpo com scroll -->
    <div class="ed-modal__scroll">

      <!-- Bloco de configuração -->
      <div id="mgr-config-painel" class="ed-modal__body">
        <div class="ed-modal__stack">

          <!-- 1. Assunto da reportagem -->
          <div>
            <label class="ed-modal__label" for="mgr-pauta">Assunto ou pauta<span class="ed-modal__req" aria-hidden="true">*</span></label>
            <textarea id="mgr-pauta" class="ed-modal__textarea" rows="2"
              placeholder="Sobre o que será a reportagem? Descreva o acontecimento, a pauta ou a história…"></textarea>
          </div>

          <!-- 2. Informações para a matéria -->
          <div>
            <label class="ed-modal__label" for="mgr-fatos">Informações e fontes<span class="ed-modal__req" aria-hidden="true">*</span></label>
            <textarea id="mgr-fatos" class="ed-modal__textarea" rows="4"
              placeholder="Nomes dos envolvidos, datas, locais, números, declarações ou contexto apurado…"></textarea>
          </div>

          <!-- 3. Configurações editoriais -->
          <div class="ed-modal__grid">
            <div>
              <label class="ed-modal__grid-label" for="mgr-estilo">Estilo editorial</label>
              <select id="mgr-estilo" class="ed-modal__select">
                <option value="jornalistico" selected>Jornalístico e profissional</option>
                <option value="informativo">Informativo e objetivo</option>
                <option value="criativo">Criativo e impactante</option>
                <option value="investigativo">Investigativo</option>
                <option value="popular">Popular e acessível</option>
              </select>
            </div>

            <div>
              <label class="ed-modal__grid-label" for="mgr-tamanho">Extensão da matéria</label>
              <select id="mgr-tamanho" class="ed-modal__select">
                <option value="curta">Curta (200–350 palavras)</option>
                <option value="media" selected>Média (400–600 palavras)</option>
                <option value="longa">Longa (700–1000 palavras)</option>
              </select>
            </div>

            <div>
              <label class="ed-modal__grid-label" for="mgr-categoria">Categoria</label>
              <select id="mgr-categoria" class="ed-modal__select">
                <?php foreach ($lista_categorias as $cat): ?>
                  <option value="<?= e($cat['nome']) ?>" <?= ((int)$cat['id'] === (int)$noticia['categoria_id']) ? 'selected' : '' ?>>
                    <?= e($cat['nome']) ?>
                  </option>
                <?php endforeach; ?>
                <?php if (empty($lista_categorias)): ?>
                  <option value="">Geral</option>
                <?php endif; ?>
              </select>
            </div>

            <div>
              <label class="ed-modal__grid-label" for="mgr-tom">Tom da reportagem</label>
              <select id="mgr-tom" class="ed-modal__select">
                <option value="neutro" selected>Neutro e factual</option>
                <option value="celebrativo">Celebrativo / positivo</option>
                <option value="critico">Crítico / reflexivo</option>
                <option value="urgente">Urgente / alerta</option>
                <option value="educativo">Educativo / didático</option>
              </select>
            </div>
          </div>

          <!-- Observação editorial discreta -->
          <div class="ed-modal__note">
            <?= ui_icon('info', 'ic--sm') ?>
            <span>Revise as informações, confirme os dados e edite o conteúdo antes de publicar.</span>
          </div>

        </div>

        <!-- Botões -->
        <div class="ed-modal__foot">
          <button type="button" class="btn" data-modal-close>Cancelar</button>
          <button type="button" id="mgr-btn-gerar" class="ed-btn-primary" onclick="gerarReportagemCompleta()">
            <?= ui_icon('pen', 'ic--sm') ?>
            <span>Gerar reportagem</span>
          </button>
        </div>
      </div>

      <!-- Estado: Carregando -->
      <div id="mgr-loading" class="ed-modal__state" style="display:none">
        <div class="ed-modal__spinner" aria-hidden="true"></div>
        <div style="font-size:15px;font-weight:600;color:#0f172a;margin-bottom:6px">Redigindo reportagem<span class="ai-loading__dots"></span></div>
        <div style="font-size:13px;color:#64748b">Estruturando título, subtítulo e corpo da matéria com base nas fontes informadas.</div>
      </div>

      <!-- Estado: Resultado -->
      <div id="mgr-resultado" class="ed-modal__body" style="display:none">

        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:14px">
          <div style="display:flex;align-items:center;gap:8px;color:#0f172a">
            <span style="color:#15803d;display:inline-flex"><?= ui_icon('check-c', 'ic--sm') ?></span>
            <strong style="font-size:14.5px">Rascunho pronto para revisão</strong>
          </div>
          <span style="font-size:12px;color:#64748b">Confira antes de aplicar</span>
        </div>

        <!-- Preview da reportagem gerada -->
        <div class="ed-preview">
          <div class="ed-preview__row ed-preview__row--muted" style="display:flex;align-items:center;justify-content:space-between;gap:10px">
            <div>
              <div class="ed-preview__meta">Chapéu</div>
              <div id="mgr-preview-chapeu" class="ed-preview__chapeu"></div>
            </div>
            <button type="button" onclick="mgr_editarCampo('chapeu')" style="font-size:11.5px;color:#64748b;background:none;border:none;cursor:pointer;text-decoration:underline">Editar</button>
          </div>

          <div class="ed-preview__row">
            <div class="ed-preview__meta">Título</div>
            <div id="mgr-preview-titulo" class="ed-preview__titulo"></div>
          </div>

          <div class="ed-preview__row">
            <div class="ed-preview__meta">Subtítulo</div>
            <div id="mgr-preview-subtitulo" class="ed-preview__subtitulo"></div>
          </div>

          <div class="ed-preview__row ed-preview__row--muted">
            <div class="ed-preview__meta">Palavras-chave</div>
            <div id="mgr-preview-keywords" style="font-size:12px;color:#334155;display:flex;flex-wrap:wrap;gap:5px"></div>
          </div>

          <div class="ed-preview__row">
            <div class="ed-preview__meta" style="margin-bottom:8px">Texto da matéria</div>
            <div id="mgr-preview-corpo" class="ed-preview__corpo"></div>
          </div>
        </div>

        <!-- Ações -->
        <div class="ed-modal__foot ed-modal__foot--between">
          <button type="button" class="btn btn--sm" onclick="gerarReportagemCompleta()">
            <?= ui_icon('restore', 'ic--sm') ?> Gerar novamente
          </button>
          <div class="ed-modal__foot-actions">
            <button type="button" class="btn" data-modal-close>Cancelar</button>
            <button type="button" class="ed-btn-primary" onclick="mgr_aplicarNoEditor()">
              <?= ui_icon('check', 'ic--sm') ?>
              <span>Aplicar no editor</span>
            </button>
          </div>
        </div>
      </div>

      <!-- Estado: Erro -->
      <div id="mgr-erro" class="ed-modal__state" style="display:none">
        <div style="color:#b91c1c;margin-bottom:10px"><?= ui_icon('alert', 'ic--lg') ?></div>
        <div id="mgr-erro-titulo" style="font-size:15px;font-weight:700;color:#b91c1c;margin-bottom:6px">Não foi possível gerar a reportagem</div>
        <div id="mgr-erro-msg" style="font-size:13px;color:#64748b;margin-bottom:18px;line-height:1.55;max-width:400px;margin-inline:auto"></div>
        <button type="button" class="btn" onclick="mgr_voltarConfig()">Voltar e tentar novamente</button>
      </div>

    </div><!-- /scroll -->
  </div>
</div>

<script>
// ---- Lógica do modal "Gerar Reportagem Completa" ----
(function () {
  var dadosGerados = null;

  window.abrirModalGerarReportagem = function () {
    mgr_mostrar('config');
    if (window.farolModal) window.farolModal.open('modal-gerar-reportagem');
    setTimeout(function () {
      var el = document.getElementById('mgr-pauta');
      if (el) el.focus();
    }, 60);
  };

  window.gerarReportagemCompleta = function () {
    var pauta  = (document.getElementById('mgr-pauta')  || {}).value  || '';
    var fatos  = (document.getElementById('mgr-fatos')  || {}).value  || '';
    var estilo = (document.getElementById('mgr-estilo') || {}).value  || 'jornalistico';
    var tam    = (document.getElementById('mgr-tamanho')|| {}).value  || 'media';
    var cat    = (document.getElementById('mgr-categoria')|| {}).value|| '';
    var tom    = (document.getElementById('mgr-tom')    || {}).value  || 'neutro';

    if (!pauta.trim()) {
      var el = document.getElementById('mgr-pauta');
      if (el) { el.focus(); el.style.border='2px solid #ef4444'; setTimeout(function(){el.style.border='';},2500); }
      if (window.farolToast) window.farolToast('⚠️ Informe a pauta / assunto principal.');
      return;
    }
    if (!fatos.trim()) {
      var el2 = document.getElementById('mgr-fatos');
      if (el2) { el2.focus(); el2.style.border='2px solid #ef4444'; setTimeout(function(){el2.style.border='';},2500); }
      if (window.farolToast) window.farolToast('⚠️ Informe os fatos e informações disponíveis.');
      return;
    }

    mgr_mostrar('loading');

    var payload = {
      csrf_token:    window.FAROL_CSRF || '',
      tipo_conteudo: 'reportagem_completa',
      modo:          'gerar',
      estilo:        estilo,
      assunto:       pauta,
      informacoes:   fatos,
      nome_jornal:   'O Farol',
      publico_alvo:  'estudantes e comunidade escolar',
      cidade:        '',
      tema_edicao:   cat,
      tamanho:       tam,
      tom:           tom,
    };

    fetch((window.FAROL_BASE_URL || '') + '/admin/api-ai-assistant.php', {
      method:  'POST',
      headers: { 'Content-Type': 'application/json' },
      body:    JSON.stringify(payload),
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (data.erro) {
        mgr_mostrarErro(data.erro, data.ajuda || '');
        return;
      }
      var s = data.sugestoes && data.sugestoes[0];
      if (!s || !s.dados) {
        mgr_mostrarErro('A IA não retornou uma estrutura válida. Tente novamente com mais informações.');
        return;
      }
      dadosGerados = s.dados;
      mgr_renderizarPreview(dadosGerados);
      mgr_mostrar('resultado');
    })
    .catch(function () {
      mgr_mostrarErro('Erro de conexão. Verifique sua internet e tente novamente.');
    });
  };

  function mgr_mostrar(estado) {
    ['mgr-config-painel','mgr-loading','mgr-resultado','mgr-erro'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.style.display = 'none';
    });
    var alvo = {
      config:    'mgr-config-painel',
      loading:   'mgr-loading',
      resultado: 'mgr-resultado',
      erro:      'mgr-erro',
    }[estado];
    var a = document.getElementById(alvo);
    if (a) a.style.display = '';
  }

  window.mgr_voltarConfig = function () { mgr_mostrar('config'); };

  function mgr_mostrarErro(msg, ajuda) {
    var t = document.getElementById('mgr-erro-titulo');
    var m = document.getElementById('mgr-erro-msg');
    if (t) t.textContent = 'Não foi possível gerar a reportagem';
    if (m) m.textContent = msg + (ajuda ? ' ' + ajuda : '');
    mgr_mostrar('erro');
  }

  function mgr_renderizarPreview(d) {
    setText('mgr-preview-chapeu', d.chapeu || '');
    setText('mgr-preview-titulo', d.titulo || '');
    setText('mgr-preview-subtitulo', d.subtitulo || '');

    // Keywords como badges
    var kwEl = document.getElementById('mgr-preview-keywords');
    if (kwEl) {
      var kws = (d.keywords || '').split(',').map(function(k){return k.trim();}).filter(Boolean);
      kwEl.innerHTML = kws.map(function(k){
        return '<span style="display:inline-block;padding:2px 8px;background:rgba(14,58,75,.08);border-radius:20px;font-size:11px;color:#0e3a4b;font-weight:600">' + esc(k) + '</span>';
      }).join('');
    }

    // Corpo como HTML
    var corpoEl = document.getElementById('mgr-preview-corpo');
    if (corpoEl) {
      corpoEl.innerHTML = d.corpo_html || esc(d.corpo || '');
    }
  }

  window.mgr_aplicarNoEditor = function () {
    if (!dadosGerados) return;
    var d = dadosGerados;

    // Aplica título
    var tit = document.querySelector('[name="titulo"]');
    if (tit) { tit.value = d.titulo || ''; tit.dispatchEvent(new Event('input',{bubbles:true})); }

    // Aplica subtítulo
    var sub = document.querySelector('[name="subtitulo"]');
    if (sub) { sub.value = d.subtitulo || ''; sub.dispatchEvent(new Event('input',{bubbles:true})); }

    // Aplica chapéu
    var chap = document.getElementById('campo-chapeu');
    if (chap) { chap.value = d.chapeu || ''; chap.dispatchEvent(new Event('input',{bubbles:true})); }

    // Aplica keywords
    var kw = document.getElementById('campo-meta-keywords');
    if (kw) { kw.value = d.keywords || ''; kw.dispatchEvent(new Event('input',{bubbles:true})); }

    // Aplica corpo no WYSIWYG
    if (d.corpo_html) {
      var wysiwyg = document.getElementById('wysiwyg-editor');
      var htmlTa  = document.getElementById('corpo-materia-html');
      if (wysiwyg) {
        wysiwyg.innerHTML = d.corpo_html;
        wysiwyg.dispatchEvent(new Event('input',{bubbles:true}));
      }
      if (htmlTa) {
        htmlTa.value = d.corpo_html;
        htmlTa.dispatchEvent(new Event('input',{bubbles:true}));
      }
      // Atualiza contadores e preview
      if (typeof updateWordCount === 'function') updateWordCount();
      if (typeof triggerPreviewUpdate === 'function') triggerPreviewUpdate(true);
    }

    if (window.farolModal) window.farolModal.close('modal-gerar-reportagem');
    if (window.farolToast) window.farolToast('✨ Reportagem aplicada no editor! Revise antes de salvar.');
  };

  window.mgr_editarCampo = function (campo) {
    if (!dadosGerados) return;
    var novo = window.prompt('Editar ' + campo + ':', dadosGerados[campo] || '');
    if (novo !== null) {
      dadosGerados[campo] = novo;
      mgr_renderizarPreview(dadosGerados);
    }
  };

  function setText(id, val) {
    var el = document.getElementById(id);
    if (el) el.textContent = val;
  }
  function esc(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }

  // ---- Sugestões e melhorias inline (sem abrir modais extras) ----
  var inlineCache = {};

  window.fecharInline = function (campo) {
    var box = document.getElementById('ai-inline-' + campo);
    if (box) { box.style.display = 'none'; box.innerHTML = ''; }
  };

  // ---- Aplicação da IA no corpo SEM perder intertítulos, imagens, links e citações ----
  var corpoAntesIA = null;

  // Parágrafos de texto do editor (filhos diretos <p> ou <div> sem blocos dentro)
  function paragrafosEditaveis() {
    var w = document.getElementById('wysiwyg-editor');
    if (!w) return [];
    return Array.prototype.filter.call(w.children, function (el) {
      var tag = el.tagName;
      if (tag !== 'P' && !(tag === 'DIV' && !el.querySelector('p,div,h1,h2,h3,h4,ul,ol,figure,blockquote,table'))) return false;
      return (el.textContent || '').trim() !== '';
    });
  }

  function textoDosParagrafos() {
    var w = document.getElementById('wysiwyg-editor');
    var ps = paragrafosEditaveis();
    if (!ps.length) return w ? (w.innerText || w.textContent || '').trim() : '';
    return ps.map(function (p) { return p.textContent.trim(); }).join('\n\n');
  }

  function paragrafoHtml(texto) {
    return esc(texto.trim()).replace(/\n/g, '<br>');
  }

  function aplicarCorpoPreservando(textoIA) {
    var w = document.getElementById('wysiwyg-editor');
    var htmlTa = document.getElementById('corpo-materia-html');
    if (!w) return false;
    if (htmlTa && htmlTa.style.display === 'block') {
      if (window.farolToast) window.farolToast('⚠️ Volte para o Editor Visual antes de aplicar a sugestão.');
      return false;
    }
    var novos = String(textoIA).split(/\n{2,}/).map(function (t) { return t.trim(); }).filter(Boolean);
    if (!novos.length) return false;
    var originais = paragrafosEditaveis();
    corpoAntesIA = w.innerHTML;

    if (!originais.length) {
      w.insertAdjacentHTML('beforeend', novos.map(function (t) { return '<p>' + paragrafoHtml(t) + '</p>'; }).join(''));
    } else if (novos.length === originais.length) {
      // Mesmo número de parágrafos: troca só os que mudaram; o resto (negrito, links) permanece intacto
      originais.forEach(function (p, i) {
        if (p.textContent.trim() !== novos[i]) p.innerHTML = paragrafoHtml(novos[i]);
      });
    } else {
      // Número diferente: reescreve só os parágrafos; títulos, imagens, listas e citações continuam no texto
      var ref = originais[0];
      novos.forEach(function (t) {
        var np = document.createElement('p');
        np.innerHTML = paragrafoHtml(t);
        ref.parentNode.insertBefore(np, ref);
      });
      originais.forEach(function (p) { p.remove(); });
      if (window.farolToast) window.farolToast('ℹ️ A IA mudou o número de parágrafos: confira a posição dos intertítulos e imagens.');
    }
    w.dispatchEvent(new Event('input', { bubbles: true }));
    if (typeof triggerPreviewUpdate === 'function') triggerPreviewUpdate(true);
    return true;
  }

  function mostrarDesfazerCorpo() {
    var box = document.getElementById('ai-inline-corpo');
    if (!box) return;
    box.style.display = 'block';
    box.innerHTML =
      '<div class="ai-inline-box__head">' +
      '  <span>✨ Melhoria aplicada ao texto</span>' +
      '  <span><button type="button" class="ai-inline-item__apply" onclick="desfazerCorpoIA()">Desfazer</button> ' +
      '  <button type="button" class="ai-inline-box__close" onclick="fecharInline(\'corpo\')" aria-label="Fechar">×</button></span>' +
      '</div>';
  }

  window.desfazerCorpoIA = function () {
    var w = document.getElementById('wysiwyg-editor');
    if (!w || corpoAntesIA === null) return;
    w.innerHTML = corpoAntesIA;
    corpoAntesIA = null;
    w.dispatchEvent(new Event('input', { bubbles: true }));
    fecharInline('corpo');
    if (window.farolToast) window.farolToast('Texto anterior restaurado.');
  };

  window.aplicarInline = function (campo, idx) {
    var lista = inlineCache[campo] || [];
    var item = lista[idx];
    if (!item || !item.texto) return;

    if (campo === 'titulo' || campo === 'subtitulo') {
      var el = document.querySelector('[name="' + campo + '"]');
      if (el) {
        el.value = item.texto;
        el.dispatchEvent(new Event('input', { bubbles: true }));
      }
    } else if (campo === 'corpo') {
      if (!aplicarCorpoPreservando(item.texto)) return;
      mostrarDesfazerCorpo();
      if (window.farolToast) window.farolToast('✨ Melhoria aplicada! Use "Desfazer" se não gostar.');
      return;
    }

    fecharInline(campo);
    if (window.farolToast) window.farolToast('✨ Melhoria aplicada!');
  };

  // ---- Sugestões de IA para meta description e palavras-chave (aba SEO) ----
  var metaCache = {};
  window.sugerirMetaIA = function (campo, btn) {
    var box = document.getElementById('ai-inline-' + campo);
    if (!box) return;
    var tit = ((document.querySelector('[name="titulo"]') || {}).value || '').trim();
    var sub = ((document.querySelector('[name="subtitulo"]') || {}).value || '').trim();
    var corpo = textoDosParagrafos();
    if (!tit && !corpo) {
      if (window.farolToast) window.farolToast('⚠️ Escreva o título ou o texto antes de pedir sugestões.');
      return;
    }
    var catSel = document.getElementById('campo-categoria');
    var catNome = catSel && catSel.selectedIndex >= 0 ? catSel.options[catSel.selectedIndex].text : '';
    var rotulo = campo === 'meta_desc' ? 'Sugestões de descrição' : 'Sugestões de palavras-chave';
    if (btn) btn.disabled = true;
    box.style.display = 'block';
    box.innerHTML = '<div class="ai-inline-box__head"><span>✨ ' + esc(rotulo) + '…</span></div><div style="font-size:12.5px">Gerando opções…</div>';

    fetch((window.FAROL_BASE_URL || '') + '/admin/api-ai-assistant.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        csrf_token: window.FAROL_CSRF || '',
        tipo_conteudo: campo,
        modo: 'gerar',
        assunto: (corpo || sub || tit).slice(0, 1500),
        informacoes: 'Título: ' + tit + (sub ? '\nSubtítulo: ' + sub : ''),
        estilo: 'jornalistico',
        nome_jornal: 'O Farol',
        tema_edicao: catNome
      })
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (btn) btn.disabled = false;
      if (data.erro || !data.sugestoes || !data.sugestoes.length) {
        box.innerHTML = '<div class="ai-inline-box__head"><span>⚠️ Não foi possível gerar</span><button type="button" class="ai-inline-box__close" onclick="fecharInline(\'' + campo + '\')">×</button></div><div style="font-size:12.5px;color:#b91c1c">' + esc(data.erro || 'Tente novamente em instantes.') + '</div>';
        return;
      }
      metaCache[campo] = data.sugestoes.slice(0, 3);
      box.innerHTML = '<div class="ai-inline-box__head"><span>✨ ' + esc(rotulo) + '</span><button type="button" class="ai-inline-box__close" onclick="fecharInline(\'' + campo + '\')" aria-label="Fechar">×</button></div>' +
        '<div class="ai-inline-list">' + metaCache[campo].map(function (s, idx) {
          return '<div class="ai-inline-item"><div class="ai-inline-item__text">' + esc(s.texto) + '</div>' +
                 '<button type="button" class="ai-inline-item__apply" onclick="aplicarMetaIA(\'' + campo + '\',' + idx + ')">Aplicar</button></div>';
        }).join('') + '</div>';
    })
    .catch(function () {
      if (btn) btn.disabled = false;
      box.innerHTML = '<div style="font-size:12.5px;color:#b91c1c">Erro de conexão. Tente novamente.</div>';
    });
  };

  window.aplicarMetaIA = function (campo, idx) {
    var item = (metaCache[campo] || [])[idx];
    var el = document.getElementById(campo === 'meta_desc' ? 'campo-meta-desc' : 'campo-meta-keywords');
    if (!item || !el) return;
    el.value = String(item.texto).trim();
    el.dispatchEvent(new Event('input', { bubbles: true }));
    fecharInline(campo);
    if (window.farolToast) window.farolToast('✨ Sugestão aplicada!');
  };

  window.sugerirInline = function (campo, acao, btn) {
    var box = document.getElementById('ai-inline-' + campo);
    if (!box) return;

    var titEl = document.querySelector('[name="titulo"]');
    var subEl = document.querySelector('[name="subtitulo"]');
    var wysiwyg = document.getElementById('wysiwyg-editor');
    var catSel = document.getElementById('campo-categoria');

    var tituloAtual = titEl ? titEl.value.trim() : '';
    var subAtual    = subEl ? subEl.value.trim() : '';
    var corpoAtual  = wysiwyg ? textoDosParagrafos() : '';
    var catNome     = catSel && catSel.selectedIndex >= 0 ? catSel.options[catSel.selectedIndex].text : '';

    var textoAlvo = campo === 'titulo' ? tituloAtual : (campo === 'subtitulo' ? subAtual : corpoAtual);

    if (campo === 'corpo' && !corpoAtual) {
      if (window.farolToast) window.farolToast('⚠️ Escreva um texto no corpo da matéria ou use "Gerar reportagem com IA".');
      return;
    }

    var usarAprimorar = (campo === 'corpo') || (textoAlvo.length > 0 && acao === 'melhorar');
    var assuntoCtx = corpoAtual
      ? corpoAtual.slice(0, 1200)
      : (tituloAtual || subAtual || catNome);

    if (!usarAprimorar && !assuntoCtx) {
      if (window.farolToast) window.farolToast('⚠️ Digite uma ideia no título/texto ou use "Gerar reportagem com IA".');
      return;
    }

    var rotulos = {
      titulo:    acao === 'melhorar' ? 'Melhorias para o título' : 'Sugestões de título',
      subtitulo: acao === 'melhorar' ? 'Ajustes para o subtítulo' : 'Sugestões de subtítulo',
      corpo:     acao === 'gramatica' ? 'Correção gramatical do texto' : 'Escrita aprimorada do texto'
    };

    if (btn) btn.disabled = true;
    box.style.display = 'block';
    box.innerHTML =
      '<div class="ai-inline-box__head">' +
      '  <span>✨ ' + esc(rotulos[campo] || 'Sugestões da IA') + '…</span>' +
      '  <button type="button" class="ai-inline-box__close" onclick="fecharInline(\'' + campo + '\')" aria-label="Fechar">×</button>' +
      '</div>' +
      '<div style="font-size:12.5px;color:var(--text-muted)">Gerando opções…</div>';

    var tipoApi = campo === 'titulo' ? 'titulo_noticia' : (campo === 'subtitulo' ? 'subtitulo_noticia' : 'descricao');

    fetch((window.FAROL_BASE_URL || '') + '/admin/api-ai-assistant.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        csrf_token: window.FAROL_CSRF || '',
        tipo_conteudo: tipoApi,
        modo: usarAprimorar ? 'aprimorar' : 'gerar',
        acao_aprimoramento: acao,
        texto_existente: textoAlvo,
        assunto: assuntoCtx,
        informacoes: tituloAtual ? ('Título: ' + tituloAtual) : '',
        estilo: 'jornalistico',
        nome_jornal: 'O Farol',
        tema_edicao: catNome
      })
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (btn) btn.disabled = false;
      if (data.erro || !data.sugestoes || !data.sugestoes.length) {
        box.innerHTML =
          '<div class="ai-inline-box__head">' +
          '  <span>⚠️ Não foi possível gerar</span>' +
          '  <button type="button" class="ai-inline-box__close" onclick="fecharInline(\'' + campo + '\')">×</button>' +
          '</div>' +
          '<div style="font-size:12.5px;color:#b91c1c">' + esc(data.erro || 'Tente novamente em instantes.') + '</div>';
        return;
      }

      inlineCache[campo] = data.sugestoes.slice(0, 3);
      var itensHtml = inlineCache[campo].map(function (s, idx) {
        return '<div class="ai-inline-item">' +
               '  <div class="ai-inline-item__text">' + esc(s.texto) + '</div>' +
               '  <button type="button" class="ai-inline-item__apply" onclick="aplicarInline(\'' + campo + '\',' + idx + ')">Aplicar</button>' +
               '</div>';
      }).join('');

      box.innerHTML =
        '<div class="ai-inline-box__head">' +
        '  <span>✨ ' + esc(rotulos[campo] || 'Sugestões') + '</span>' +
        '  <button type="button" class="ai-inline-box__close" onclick="fecharInline(\'' + campo + '\')" aria-label="Fechar">×</button>' +
        '</div>' +
        '<div class="ai-inline-list">' + itensHtml + '</div>';
    })
    .catch(function () {
      if (btn) btn.disabled = false;
      box.innerHTML =
        '<div class="ai-inline-box__head">' +
        '  <span>⚠️ Erro de conexão</span>' +
        '  <button type="button" class="ai-inline-box__close" onclick="fecharInline(\'' + campo + '\')">×</button>' +
        '</div>' +
        '<div style="font-size:12.5px;color:#b91c1c">Verifique sua conexão e tente novamente.</div>';
    });
  };
})();
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
