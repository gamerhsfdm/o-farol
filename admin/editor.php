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

$id = (int)($_GET['id'] ?? 0);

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
        $stmtMid = $pdo->query("SELECT id, nome_arquivo, caminho, alt_text, legenda, credito FROM media_library ORDER BY id DESC LIMIT 40");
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
    'status' => 'rascunho'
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

// Processar Salvamento via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_salvar'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = 'Não foi possível validar a solicitação. Atualize a página e tente novamente.';
    } else {
    $acao = $_POST['acao_salvar']; // 'rascunho', 'revisao', 'aprovado', 'agendado', 'publicar', 'arquivar'
    $status_novo = match($acao) {
        'publicar' => 'publicado',
        'revisao' => 'revisao',
        'aprovado' => 'aprovado',
        'agendado' => 'agendado',
        'arquivar' => 'arquivado',
        default => 'rascunho'
    };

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
    $credito_foto = trim($_POST['credito_foto'] ?? '');
    $posicao_homepage = trim($_POST['posicao_homepage'] ?? 'nenhuma');
    $ordem_home = (int)($_POST['ordem_home'] ?? 0);
    $meta_keywords = trim($_POST['meta_keywords'] ?? '');
    $meta_description = trim($_POST['meta_description'] ?? '');

    $autores_selecionados = array_map('intval', (array)($_POST['autores_ids'] ?? []));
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
                    $stmtUp = $pdo->prepare("UPDATE noticias SET categoria_id = ?, edicao_id = ?, titulo = ?, subtitulo = ?, conteudo = ?, chapeu = ?, citacao_destaque = ?, citacao_autor = ?, imagem_capa = ?, legenda_capa = ?, credito_foto = ?, posicao_homepage = ?, ordem_home = ?, meta_keywords = ?, meta_description = ?, slug = ?, tempo_leitura = ?, professor_orientador = ?, status = ?, agendado_para = ?, publicado_em = CASE WHEN ? = 'publicado' AND publicado_em IS NULL THEN NOW() ELSE publicado_em END, atualizado_em = NOW() WHERE id = ?");
                    $stmtUp->execute([
                        $categoria_id, $edicao_id, $titulo, $subtitulo, $conteudo,
                        $chapeu, $citacao_destaque, $citacao_autor, $imagem_capa,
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
                    $stmtIn = $pdo->prepare("INSERT INTO noticias (categoria_id, edicao_id, titulo, subtitulo, conteudo, chapeu, citacao_destaque, citacao_autor, imagem_capa, legenda_capa, credito_foto, posicao_homepage, ordem_home, meta_keywords, meta_description, slug, tempo_leitura, professor_orientador, status, agendado_para, publicado_em, criado_em, criado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CASE WHEN ? = 'publicado' THEN NOW() ELSE NULL END, NOW(), ?)");
                    $stmtIn->execute([
                        $categoria_id, $edicao_id, $titulo, $subtitulo, $conteudo,
                        $chapeu, $citacao_destaque, $citacao_autor, $imagem_capa,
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
                if ($aviso_checklist !== '') {
                    $mensagem = '';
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

<form method="POST" action="" id="form-editor" data-dirty-guard>
  <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
  <input type="hidden" name="id" value="<?= $id ?>">
  <input type="hidden" name="forcar_checklist" id="forcar-checklist" value="0">

  <!-- Barra de ações do editor -->
  <div class="editor-bar">
    <div class="row row--wrap">
      <a href="<?= BASE_URL ?>/admin/noticias.php" class="btn btn--ghost btn--sm"><?= ui_icon('arrow-l', 'ic--sm') ?> Notícias</a>
      <?= str_replace('<span ', '<span data-dirty-flag ', $id > 0 ? ui_news_status((string)($noticia['status'] ?? 'rascunho')) : ui_badge('Nova reportagem', 'brand')) ?>

      <!-- Seletor de Modo de Exibição -->
      <div class="preview-view-tabs" role="group" aria-label="Modo de Exibição">
        <button type="button" class="preview-tab-btn is-active" id="btn-mode-edit" onclick="setEditorMode('edit')">Editar</button>
        <button type="button" class="preview-tab-btn" id="btn-mode-split" onclick="setEditorMode('split')">Dividido</button>
        <button type="button" class="preview-tab-btn" id="btn-mode-preview" onclick="setEditorMode('preview')">Só Preview</button>
      </div>
    </div>
    <div class="editor-bar__actions">
      <!-- Indicador de Autosave -->
      <span id="autosave-status" style="font-size:12px;color:var(--text-muted);display:inline-flex;align-items:center;gap:4px">
        <span class="autosave-dot" style="display:inline-block;width:7px;height:7px;border-radius:50%;background:#10b981"></span>
        <span id="autosave-label">Pronto</span>
      </span>

      <?php if ($id > 0): ?>
        <a href="<?= BASE_URL ?>/admin/preview.php?id=<?= $id ?>" target="_blank" rel="noopener" class="btn btn--sm"><?= ui_icon('external', 'ic--sm') ?> Preview em nova aba</a>
      <?php endif; ?>
      <?php if ($id > 0 && !empty($noticia['slug']) && $noticia['status'] === 'publicado'): ?>
        <a href="<?= BASE_URL ?>/noticia.php?slug=<?= urlencode((string)$noticia['slug']) ?>" target="_blank" rel="noopener" class="btn btn--sm"><?= ui_icon('eye', 'ic--sm') ?> Ver no site</a>
      <?php endif; ?>
      <?php if ($id > 0): ?>
        <a href="<?= BASE_URL ?>/admin/history.php?id=<?= $id ?>" class="btn btn--sm"><?= ui_icon('history', 'ic--sm') ?> Histórico</a>
      <?php endif; ?>
      <button type="submit" name="acao_salvar" value="rascunho" class="btn btn--sm"><?= ui_icon('save', 'ic--sm') ?> Salvar rascunho</button>
      <button type="submit" name="acao_salvar" value="revisao" class="btn btn--sm"><?= ui_icon('send', 'ic--sm') ?> Enviar p/ revisão</button>
      <?php if (can('noticias.aprovar')): ?>
        <button type="submit" name="acao_salvar" value="aprovado" class="btn btn--sm" style="background:#0284c7;color:#fff"><?= ui_icon('check', 'ic--sm') ?> Aprovar</button>
      <?php endif; ?>
      <?php if (can('noticias.publicar')): ?>
        <button type="submit" name="acao_salvar" value="publicar" class="btn btn--primary btn--sm">Publicar</button>
      <?php endif; ?>
      <?php if (can('noticias.arquivar')): ?>
        <button type="submit" name="acao_salvar" value="arquivar" class="btn btn--ghost btn--sm" onclick="return confirm('Deseja arquivar esta notícia? Ela sairá do ar.');">Arquivar</button>
      <?php endif; ?>
    </div>
  </div>

  <?= ui_alerts($mensagem, $erro, $aviso_checklist ?? '') ?>
  <?php if ($erro_carga !== ''): ?><?= ui_load_error($erro_carga) ?><?php endif; ?>
  <?php if ($pdo && empty($lista_categorias) && $erro_carga === ''): ?>
    <?= ui_alerts('', '', 'Nenhuma categoria ativa encontrada. Cadastre uma categoria antes de salvar a reportagem.') ?>
  <?php endif; ?>

  <!-- Avisos Visuais de Pendências Editoriais -->
  <div id="box-avisos-pendencias" class="editorial-warnings-bar" style="display:none">
    <span style="font-weight:700">Avisos de publicação:</span>
    <span id="pendencias-lista" style="display:inline-flex;gap:6px;flex-wrap:wrap"></span>
  </div>

  <div class="editor-layout" id="editor-main-layout">

    <!-- Folha de redação -->
    <div class="paper">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:8px">
        <div class="paper__eyebrow" id="eyebrow-categoria" style="margin-bottom:0"><?= e(mb_strtoupper((string)$noticia['categoria_nome'])) ?></div>
        <button type="button" id="btn-gerar-reportagem-ia" class="ed-btn-primary" onclick="abrirModalGerarReportagem()" style="height:34px;padding:0 14px;font-size:12.5px">
          <?= ui_icon('pen', 'ic--sm') ?>
          <span>Gerar reportagem com IA</span>
        </button>
      </div>

      <!-- Título e sugestões inline -->
      <textarea name="titulo" rows="1" placeholder="Título da reportagem" required data-autogrow class="paper__title" aria-label="Título"><?= e($noticia['titulo']) ?></textarea>
      <div class="ai-inline-actions">
        <button type="button" class="ai-chip-btn" onclick="sugerirInline('titulo', 'melhorar', this)">✨ Melhorar título</button>
        <button type="button" class="ai-chip-btn" onclick="sugerirInline('titulo', 'alternativas', this)">💡 Sugerir títulos</button>
      </div>
      <div id="ai-inline-titulo" class="ai-inline-box" style="display:none"></div>

      <!-- Subtítulo e sugestões inline -->
      <textarea name="subtitulo" rows="1" placeholder="Subtítulo ou resumo da reportagem" data-autogrow class="paper__sub" aria-label="Subtítulo"><?= e($noticia['subtitulo']) ?></textarea>
      <div class="ai-inline-actions">
        <button type="button" class="ai-chip-btn" onclick="sugerirInline('subtitulo', 'melhorar', this)">✨ Ajustar subtítulo</button>
        <button type="button" class="ai-chip-btn" onclick="sugerirInline('subtitulo', 'alternativas', this)">💡 Sugerir subtítulos</button>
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
        <button type="button" class="icon-btn icon-btn--sm" onclick="insertLinkPrompt()" title="Inserir Link (Ctrl+K)" aria-label="Inserir link"><?= ui_icon('link') ?></button>
        <button type="button" class="icon-btn icon-btn--sm" onclick="execCmd('unlink')" title="Remover Link" aria-label="Remover link"><?= ui_icon('x', 'ic--sm') ?></button>
        <span class="rte__sep"></span>
        <button type="button" class="icon-btn icon-btn--sm" onclick="execCmd('insertUnorderedList')" title="Lista com Marcadores" aria-label="Lista"><?= ui_icon('list') ?></button>
        <button type="button" class="icon-btn icon-btn--sm" onclick="execCmd('insertOrderedList')" title="Lista Numerada" aria-label="Lista numerada">1.</button>
        <button type="button" class="icon-btn icon-btn--sm" onclick="execCmd('formatBlock', '<blockquote>')" title="Citação Editorial" aria-label="Citação"><?= ui_icon('quote') ?></button>
        <span class="rte__sep"></span>
        <button type="button" class="icon-btn icon-btn--sm" onclick="openMediaModalForBody()" title="Inserir Imagem da Biblioteca" aria-label="Imagem da biblioteca"><?= ui_icon('image') ?></button>
        <span class="rte__sep"></span>
        <button type="button" class="icon-btn icon-btn--sm" onclick="execCmd('undo')" title="Desfazer (Ctrl+Z)" aria-label="Desfazer"><?= ui_icon('arrow-l', 'ic--sm') ?></button>
        <button type="button" class="icon-btn icon-btn--sm" onclick="execCmd('redo')" title="Refazer (Ctrl+Y / Ctrl+Shift+Z)" aria-label="Refazer"><?= ui_icon('arrow-r', 'ic--sm') ?></button>
        <span class="rte__sep"></span>
        <button type="button" class="ai-chip-btn" onclick="sugerirInline('corpo', 'gramatica', this)" title="Corrigir ortografia e gramática do texto">✨ Corrigir texto</button>
        <button type="button" class="ai-chip-btn" onclick="sugerirInline('corpo', 'melhorar', this)" title="Aprimorar clareza e escrita do texto">✨ Aprimorar escrita</button>
      </div>
      <div id="ai-inline-corpo" class="ai-inline-box" style="display:none"></div>

      <!-- Área do Editor Visual (contenteditable) + Sincronização com o textarea oculto/HTML -->
      <div class="wysiwyg-wrapper">
        <div id="wysiwyg-editor" class="wysiwyg-content" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Corpo da matéria"><?= sanitize_html_content($noticia['conteudo']) ?></div>
        <textarea name="conteudo" id="corpo-materia-html" style="display:none" class="textarea editor-body" aria-label="HTML da matéria"><?= e($noticia['conteudo']) ?></textarea>

        <div class="wysiwyg-footer">
          <div class="wysiwyg-counters">
            <span><strong id="contador-palavras">0</strong> palavras</span>
            <span>•</span>
            <span><strong id="contador-caracteres">0</strong> caracteres</span>
            <span>•</span>
            <span>Tempo sugerido: <strong id="sugestao-leitura">1</strong> min</span>
          </div>
          <div>
            <button type="button" id="btn-toggle-html" class="wysiwyg-mode-btn" onclick="toggleHtmlMode()">Ver Código HTML</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Painel de Preview ao Vivo -->
    <div class="preview-pane" id="painel-preview" style="display:none">
      <div class="preview-pane__bar">
        <!-- Abas de Visão (Matéria, Card Capa, Card Editoria) -->
        <div class="preview-view-tabs" role="tablist">
          <button type="button" class="preview-tab-btn is-active" id="tab-view-materia" onclick="setPreviewView('materia')">Página da Matéria</button>
          <button type="button" class="preview-tab-btn" id="tab-view-card-home" onclick="setPreviewView('card_home')">Card na Capa</button>
          <button type="button" class="preview-tab-btn" id="tab-view-card-cat" onclick="setPreviewView('card_categoria')">Card na Editoria</button>
        </div>

        <!-- Seletor de Dispositivo (Desktop, Tablet, Celular) -->
        <div class="preview-device-tabs" role="group" aria-label="Dispositivo">
          <button type="button" class="preview-tab-btn is-active" id="btn-dev-desktop" onclick="setPreviewDevice('desktop')" title="Desktop (1180px)">Desktop</button>
          <button type="button" class="preview-tab-btn" id="btn-dev-tablet" onclick="setPreviewDevice('tablet')" title="Tablet (768px)">Tablet</button>
          <button type="button" class="preview-tab-btn" id="btn-dev-mobile" onclick="setPreviewDevice('mobile')" title="Celular (390px)">Celular</button>
        </div>
      </div>

      <div class="preview-pane__body">
        <div class="preview-viewport-wrap device--desktop" id="preview-viewport-wrap">
          <iframe id="iframe-live-preview" name="iframe-live-preview" class="preview-iframe" title="Pré-visualização da matéria"></iframe>
        </div>
      </div>
    </div>

    <!-- Painel lateral com Seções Recolhíveis (Accordion) -->
    <div class="card" id="painel-lateral-editor" style="padding:0;overflow:hidden">
      
      <!-- 0. CHECKLIST DE PUBLICAÇÃO -->
      <details class="side-details" open>
        <summary>Checklist de publicação <span id="checklist-resumo" class="badge" style="margin-left:6px"></span></summary>
        <div class="side-details-content">
          <ul id="checklist-lista" style="list-style:none;margin:0;padding:0;display:grid;gap:6px;font-size:12.5px"></ul>
          <span class="hint" style="margin-top:8px;display:block"><?= farol_checklist_bloqueia() ? 'Itens obrigatórios bloqueiam aprovar, agendar e publicar.' : 'O bloqueio por checklist está desligado nas configurações: itens obrigatórios apenas avisam.' ?></span>
        </div>
      </details>

      <!-- 1. PUBLICAÇÃO BÁSICA & EDIÇÃO -->
      <details class="side-details" open>
        <summary>Publicação &amp; Edição</summary>
        <div class="side-details-content">
          <div class="field">
            <label class="label" for="campo-status">Status Editorial da Matéria</label>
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
            <label class="label" for="campo-agendado-para">Data e Hora de Publicação Automática</label>
            <input type="datetime-local" name="agendado_para" id="campo-agendado-para" value="<?= !empty($noticia['agendado_para']) ? date('Y-m-d\TH:i', strtotime($noticia['agendado_para'])) : '' ?>" class="input">
            <span class="hint">A matéria será publicada automaticamente pelo cron nesta data.</span>
          </div>

          <div class="field">
            <label class="label" for="campo-categoria">Categoria Editorial *</label>
            <select name="categoria_id" id="campo-categoria" class="select" required>
              <?php foreach ($lista_categorias as $cat): ?>
                <option value="<?= (int)$cat['id'] ?>" <?= ((int)$cat['id'] === (int)$noticia['categoria_id']) ? 'selected' : '' ?>><?= e($cat['nome']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label class="label" for="campo-edicao">Edição Vinculada do Jornal</label>
            <select name="edicao_id" id="campo-edicao" class="select">
              <option value="">Sem vínculo de edição (Publicação isolada)</option>
              <?php foreach ($lista_edicoes as $ed): ?>
                <option value="<?= (int)$ed['id'] ?>" <?= ((int)$ed['id'] === (int)($noticia['edicao_id'] ?? 0)) ? 'selected' : '' ?>>
                  Edição Nº <?= (int)$ed['numero'] ?> — <?= e($ed['mes_ano']) ?> (<?= e($ed['titulo']) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label class="label">Autores Discentes (Múltipla Seleção) *</label>
            <div class="authors-multiselect-list">
              <?php foreach ($lista_autores as $aut): 
                $isChecked = in_array((int)$aut['id'], (array)$noticia['autores_ids'], true);
              ?>
                <label class="author-checkbox-label">
                  <input type="checkbox" name="autores_ids[]" value="<?= (int)$aut['id'] ?>" data-nome="<?= e($aut['nome']) ?>" <?= $isChecked ? 'checked' : '' ?>>
                  <span><strong><?= e($aut['nome']) ?></strong> <small class="muted">(<?= e((string)($aut['turma'] ?? $aut['cargo'] ?? '')) ?>)</small></span>
                </label>
              <?php endforeach; ?>
            </div>
            <span class="hint">Selecione todos os alunos autores desta cobertura.</span>
          </div>

          <div class="field">
            <label class="label" for="campo-orientador">Professor Orientador Pedagógico</label>
            <input type="text" name="professor_orientador" id="campo-orientador" value="<?= e((string)$noticia['professor_orientador']) ?>" placeholder="Ex: Prof. Dr. Hamilton Queiroz" class="input">
          </div>

          <div class="field">
            <label class="label" for="campo-leitura">Tempo de Leitura <small>(minutos)</small></label>
            <input type="number" name="tempo_leitura" id="campo-leitura" value="<?= e((string)$noticia['tempo_leitura']) ?>" min="1" max="60" class="input">
          </div>
        </div>
      </details>

      <!-- 2. ELEMENTOS EDITORIAIS DE DESTAQUE -->
      <details class="side-details" open>
        <summary>Elementos Editoriais</summary>
        <div class="side-details-content">
          <div class="field">
            <label class="label" for="campo-chapeu">Chapéu Editorial</label>
            <input type="text" name="chapeu" id="campo-chapeu" value="<?= e((string)($noticia['chapeu'] ?? '')) ?>" placeholder="Ex: PREMIAÇÃO NACIONAL, SEMIFINAL" class="input">
            <span class="hint">Exibido em caixa alta logo acima do título.</span>
          </div>

          <div class="field">
            <label class="label" for="campo-citacao">Citação em Destaque (Pull Quote)</label>
            <textarea name="citacao_destaque" id="campo-citacao" rows="2" placeholder="Frase marcante da entrevista ou matéria..." class="textarea"><?= e((string)($noticia['citacao_destaque'] ?? '')) ?></textarea>
          </div>

          <div class="field">
            <label class="label" for="campo-citacao-autor">Autor da Citação</label>
            <input type="text" name="citacao_autor" id="campo-citacao-autor" value="<?= e((string)($noticia['citacao_autor'] ?? '')) ?>" placeholder="Ex: Beatriz Vasconcelos, 3º Ano Automação" class="input">
          </div>
        </div>
      </details>

      <!-- 3. IMAGEM DE CAPA & CRÉDITOS -->
      <details class="side-details" open>
        <summary>Imagem de Capa &amp; Créditos</summary>
        <div class="side-details-content">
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
            <label class="label" for="campo-credito-foto">Crédito Fotográfico da Capa</label>
            <input type="text" name="credito_foto" id="campo-credito-foto" value="<?= e((string)($noticia['credito_foto'] ?? '')) ?>" placeholder="Ex: Foto: Marina Costa / O Farol" class="input">
          </div>
        </div>
      </details>

      <!-- 4. POSICIONAMENTO NA CAPA (HOMEPAGE) -->
      <details class="side-details">
        <summary>Posicionamento na Capa</summary>
        <div class="side-details-content">
          <div class="field">
            <label class="label" for="campo-posicao-home">Posição de Destaque na Capa</label>
            <select name="posicao_homepage" id="campo-posicao-home" class="select" onchange="checkHomepagePositionConflict()">
              <option value="nenhuma" <?= ($noticia['posicao_homepage'] === 'nenhuma') ? 'selected' : '' ?>>Nenhuma (Fluxo cronológico normal)</option>
              <option value="manchete_hero" <?= ($noticia['posicao_homepage'] === 'manchete_hero') ? 'selected' : '' ?>>Manchete Principal (Hero Superior)</option>
              <option value="ciencia_tecnica" <?= ($noticia['posicao_homepage'] === 'ciencia_tecnica') ? 'selected' : '' ?>>Ciência &amp; Prática Técnica</option>
              <option value="jogos_esportes" <?= ($noticia['posicao_homepage'] === 'jogos_esportes') ? 'selected' : '' ?>>Jogos Escolares Interclasses</option>
              <option value="cultura_empreendedorismo" <?= ($noticia['posicao_homepage'] === 'cultura_empreendedorismo') ? 'selected' : '' ?>>Cultura &amp; Empreendedorismo</option>
              <option value="coluna_opiniao" <?= ($noticia['posicao_homepage'] === 'coluna_opiniao') ? 'selected' : '' ?>>Coluna de Opinião &amp; Cotidiano</option>
            </select>
          </div>

          <div id="box-conflito-posicao" style="display:none;padding:10px;background:#fef2f2;border:1px solid #fecaca;border-radius:var(--r-sm);font-size:12px;color:#991b1b">
            ⚠️ <strong>Atenção:</strong> Esta posição na capa está atualmente ocupada por: <em id="titulo-materia-substituida"></em>. Ao publicar, ela será substituída por esta reportagem.
          </div>

          <div class="field">
            <label class="label" for="campo-ordem-home">Ordem de Prioridade na Home</label>
            <input type="number" name="ordem_home" id="campo-ordem-home" value="<?= (int)($noticia['ordem_home'] ?? 0) ?>" class="input">
            <span class="hint">Valores menores aparecem primeiro dentro da mesma seção.</span>
          </div>
        </div>
      </details>

      <!-- 5. URL AMIGÁVEL & SLUG EM TEMPO REAL -->
      <details class="side-details" open>
        <summary>URL Amigável (Slug)</summary>
        <div class="side-details-content">
          <div class="field">
            <label class="label" for="campo-slug">Slug da Matéria</label>
            <input type="text" name="slug" id="campo-slug" value="<?= e((string)$noticia['slug']) ?>" placeholder="gerado a partir do título" class="input mono">
            <div id="slug-feedback" style="margin-top:4px;font-size:11.5px"></div>
            <span class="hint">/noticia/<span id="slug-preview"><?= e((string)$noticia['slug']) ?></span></span>
            <?php if ($id > 0 && $noticia['status'] === 'publicado'): ?>
              <div id="slug-change-warning" style="display:none;margin-top:6px;padding:8px;background:#fffbeb;border:1px solid #fef3c7;border-radius:4px;font-size:11.5px;color:#b45309">
                ⚠️ <strong>Aviso:</strong> Esta matéria já foi publicada. Alterar o slug pode quebrar links compartilhados anteriormente.
              </div>
            <?php endif; ?>
          </div>
        </div>
      </details>

      <!-- 6. OTIMIZAÇÃO PARA BUSCADORES (SEO) & PREVIEW GOOGLE -->
      <details class="side-details">
        <summary>SEO &amp; Redes Sociais</summary>
        <div class="side-details-content">
          <div class="field">
            <label class="label" for="campo-meta-desc">Meta Description <small>(<span id="char-count-meta">0</span> / 155 carac.)</small></label>
            <textarea name="meta_description" id="campo-meta-desc" rows="3" maxlength="180" placeholder="Resumo atrativo para motores de busca e compartilhamento..." class="textarea"><?= e((string)($noticia['meta_description'] ?? '')) ?></textarea>
          </div>

          <div class="field">
            <label class="label" for="campo-meta-keywords">Palavras-chave (Keywords)</label>
            <input type="text" name="meta_keywords" id="campo-meta-keywords" value="<?= e((string)($noticia['meta_keywords'] ?? '')) ?>" placeholder="robótica, sesc, senac, inovação, ciência" class="input">
          </div>

          <!-- Snippet Google Preview -->
          <div>
            <span class="label" style="margin-bottom:6px">Pré-visualização no Google</span>
            <div class="seo-google-snippet">
              <div class="seo-google-url"><?= BASE_URL ?>/noticia/<span id="seo-preview-slug"><?= e((string)$noticia['slug']) ?></span></div>
              <div class="seo-google-title" id="seo-preview-title"><?= e($noticia['titulo'] ?: 'Título da reportagem') ?> — O FAROL</div>
              <div class="seo-google-desc" id="seo-preview-desc"><?= e($noticia['meta_description'] ?: ($noticia['subtitulo'] ?: 'Leia a cobertura completa no jornal escolar O Farol.')) ?></div>
            </div>
          </div>
        </div>
      </details>

      <!-- 7. NOTAS EDITORIAIS INTERNAS (Diálogo Orientador-Redator) -->
      <?php if ($id > 0): ?>
      <details class="side-details" open>
        <summary>Notas Editoriais (Orientação) <span id="notas-count-badge" class="badge badge--brand badge--sm" style="display:none">0</span></summary>
        <div class="side-details-content">
          <div id="lista-notas-editoriais" style="max-height:220px;overflow-y:auto;display:flex;flex-direction:column;gap:8px;margin-bottom:10px">
            <span class="muted text-sm">Carregando notas...</span>
          </div>
          <div class="field" style="margin-bottom:6px">
            <textarea id="novo-texto-nota" rows="2" placeholder="Orientação ou observação para a equipe..." class="textarea" style="font-size:12.5px"></textarea>
          </div>
          <button type="button" class="btn btn--sm btn--primary" onclick="adicionarNotaEditorial()"><?= ui_icon('plus', 'ic--sm') ?> Adicionar nota</button>
        </div>
      </details>
      <?php endif; ?>

    </div>

  </div>
</form>

<!-- Modal: Inserção de Imagem com Acessibilidade (Alt, Legenda, Crédito Obrigatórios) -->
<div id="modal-inserir-midia" class="modal" role="dialog" aria-modal="true" aria-labelledby="titulo-inserir-midia">
  <div class="modal__panel" style="max-width:680px">
    <div class="modal__head">
      <h3 class="modal__title" id="titulo-inserir-midia">Biblioteca de Mídia — Selecionar Imagem</h3>
      <button type="button" class="icon-btn icon-btn--sm" data-modal-close aria-label="Fechar"><?= ui_icon('x') ?></button>
    </div>
    <div class="modal__body stack stack--sm">
      <div style="max-height:240px;overflow-y:auto;display:grid;grid-template-columns:repeat(auto-fill, minmax(110px, 1fr));gap:8px;padding:4px">
        <?php foreach ($lista_midias as $m): ?>
          <button type="button" class="media-item" onclick="selectMediaForModal(<?= e((string)json_encode($m)) ?>)" style="cursor:pointer">
            <img src="<?= BASE_URL ?>/<?= e($m['caminho']) ?>" alt="<?= e($m['alt_text'] ?? '') ?>" class="media-item__img" style="aspect-ratio:1;object-fit:cover">
            <div class="media-item__name truncate-1"><?= e($m['nome_arquivo']) ?></div>
          </button>
        <?php endforeach; ?>
      </div>

      <div class="card" style="padding:14px;background:var(--surface-2);border:1px solid var(--line)">
        <input type="hidden" id="modal-midia-caminho">
        <input type="hidden" id="modal-midia-contexto" value="body"> <!-- 'body' ou 'capa' -->

        <div class="field">
          <label class="label" for="modal-midia-alt">Texto Alternativo (Alt Text) * <small>(Obrigatório para acessibilidade)</small></label>
          <input type="text" id="modal-midia-alt" class="input" placeholder="Descreva a imagem para leitores de tela..." required>
        </div>
        <div id="modal-midia-fields-extras">
          <div class="field">
            <label class="label" for="modal-midia-legenda">Legenda da Imagem *</label>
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
      <button type="button" class="btn btn--primary" id="btn-confirmar-inserir-midia" onclick="confirmMediaInsertion()">Inserir Imagem</button>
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
  var isHtmlView = false;
  var iframe = document.getElementById('iframe-live-preview');
  var currentView = 'materia';
  var currentDevice = 'desktop';
  var currentMode = 'edit';
  var debounceTimer = null;
  var savedRange = null;

  // 1. Sincronização WYSIWYG <-> Textarea HTML
  function syncWysiwygToTextarea() {
    if (!isHtmlView && wysiwyg && htmlTextarea) {
      htmlTextarea.value = wysiwyg.innerHTML;
    }
  }

  function syncTextareaToWysiwyg() {
    if (isHtmlView && wysiwyg && htmlTextarea) {
      wysiwyg.innerHTML = htmlTextarea.value;
    }
  }

  // 2. Alternar entre Modo Visual e Modo Código HTML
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

  // 3. Execução de comandos do editor com suporte a seleção preservada
  window.execCmd = function (cmd, val) {
    if (isHtmlView) return;
    wysiwyg.focus();
    document.execCommand(cmd, false, val || null);
    syncWysiwygToTextarea();
    updateWordCount();
    triggerPreviewUpdate(false);
  };

  // Atalhos de teclado (Ctrl+B, Ctrl+I, Ctrl+K, Ctrl+Z, Ctrl+Y)
  wysiwyg.addEventListener('keydown', function (e) {
    if (e.ctrlKey || e.metaKey) {
      if (e.key === 'b' || e.key === 'B') {
        e.preventDefault();
        execCmd('bold');
      } else if (e.key === 'i' || e.key === 'I') {
        e.preventDefault();
        execCmd('italic');
      } else if (e.key === 'k' || e.key === 'K') {
        e.preventDefault();
        insertLinkPrompt();
      }
    }
  });

  // Limpeza de estilos colados de Word / Google Docs
  wysiwyg.addEventListener('paste', function (e) {
    e.preventDefault();
    var text = (e.clipboardData || window.clipboardData).getData('text/html') || (e.clipboardData || window.clipboardData).getData('text/plain');

    if (text) {
      // Limpeza de tags desnecessárias e atributos de estilo
      var temp = document.createElement('div');
      temp.innerHTML = text;

      // Remove comentários Mso e tags <style>
      temp.querySelectorAll('style, script, meta, link').forEach(function(el){ el.remove(); });
      temp.querySelectorAll('*').forEach(function(el){
        el.removeAttribute('style');
        el.removeAttribute('class');
        el.removeAttribute('lang');
      });

      var cleanHtml = temp.innerHTML.replace(/<!--[\s\S]*?-->/g, '');
      document.execCommand('insertHTML', false, cleanHtml);
      syncWysiwygToTextarea();
      updateWordCount();
      triggerPreviewUpdate(false);
    }
  });

  // Inserir link com validação
  window.insertLinkPrompt = function () {
    if (isHtmlView) return;
    var url = window.prompt('Digite a URL do link (ex: https://...):');
    if (url) {
      url = url.trim();
      if (!/^https?:\/\//i.test(url) && !/^mailto:/i.test(url) && !url.startsWith('/')) {
        url = 'https://' + url;
      }
      execCmd('createLink', url);
    }
  };

  // Contagem de palavras, caracteres e cálculo de tempo de leitura (~200 palavras/min)
  function updateWordCount() {
    var text = wysiwyg.innerText || wysiwyg.textContent || '';
    var words = text.trim().split(/\s+/).filter(function(w){ return w.length > 0; });
    var wordCount = words.length;
    var charCount = text.length;

    var cw = document.getElementById('contador-palavras');
    var cc = document.getElementById('contador-caracteres');
    var cl = document.getElementById('sugestao-leitura');
    if (cw) cw.textContent = wordCount;
    if (cc) cc.textContent = charCount;

    var readingTime = Math.max(1, Math.ceil(wordCount / 200));
    if (cl) cl.textContent = readingTime;

    var campoLeitura = document.getElementById('campo-leitura');
    var bylineLeitura = document.getElementById('byline-leitura');
    // Atualiza automaticamente o campo de minutos se ainda não tiver sido editado manualmente
    if (campoLeitura && (!campoLeitura.value || campoLeitura.dataset.userEdited !== 'true')) {
      campoLeitura.value = readingTime;
      if (bylineLeitura) bylineLeitura.textContent = readingTime;
    }
  }

  document.getElementById('campo-leitura')?.addEventListener('input', function(){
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

  // 4. Modal de Inserção de Imagem com Acessibilidade (media_library)
  var modalMidia = document.getElementById('modal-inserir-midia');
  window.openMediaModalForBody = function () {
    document.getElementById('modal-midia-contexto').value = 'body';
    document.getElementById('modal-midia-fields-extras').style.display = 'block';
    document.getElementById('modal-midia-caminho').value = '';
    document.getElementById('modal-midia-alt').value = '';
    document.getElementById('modal-midia-legenda').value = '';
    document.getElementById('modal-midia-credito').value = 'Redação O Farol';
    
    // Salva seleção atual do editor
    var sel = window.getSelection();
    if (sel.getRangeAt && sel.rangeCount) {
      savedRange = sel.getRangeAt(0);
    }

    if (modalMidia) modalMidia.classList.add('is-open');
  };

  window.openMediaModalForCover = function () {
    document.getElementById('modal-midia-contexto').value = 'capa';
    document.getElementById('modal-midia-fields-extras').style.display = 'none';
    document.getElementById('modal-midia-caminho').value = '';
    document.getElementById('modal-midia-alt').value = '';
    if (modalMidia) modalMidia.classList.add('is-open');
  };

  window.selectMediaForModal = function (media) {
    document.getElementById('modal-midia-caminho').value = media.caminho;
    document.getElementById('modal-midia-alt').value = media.alt_text || media.nome_arquivo || '';
    document.getElementById('modal-midia-legenda').value = media.legenda || '';
    document.getElementById('modal-midia-credito').value = media.credito || 'Redação O Farol';
  };

  window.confirmMediaInsertion = function () {
    var caminho = document.getElementById('modal-midia-caminho').value;
    var alt = document.getElementById('modal-midia-alt').value.trim();
    var legenda = document.getElementById('modal-midia-legenda').value.trim();
    var credito = document.getElementById('modal-midia-credito').value.trim();
    var contexto = document.getElementById('modal-midia-contexto').value;

    if (!caminho) {
      alert('Selecione uma imagem na lista acima.');
      return;
    }
    if (!alt) {
      alert('O texto alternativo (alt) é obrigatório para acessibilidade.');
      return;
    }

    if (contexto === 'capa') {
      var campoCapa = document.getElementById('campo-capa');
      if (campoCapa) {
        campoCapa.value = caminho;
        campoCapa.dispatchEvent(new Event('input', { bubbles: true }));
      }
      modalMidia.classList.remove('is-open');
      return;
    }

    // Inserção no corpo da matéria como <figure><img ...><figcaption>...</figcaption></figure>
    if (!legenda) {
      alert('A legenda da imagem é obrigatória para matérias editoriais.');
      return;
    }

    var imgUrl = (caminho.startsWith('http://') || caminho.startsWith('https://')) ? caminho : base + '/' + caminho.replace(/^\/+/, '');
    var figureHtml = '<figure class="editorial-body-figure"><img src="' + imgUrl + '" alt="' + alt.replace(/"/g, '&quot;') + '"><figcaption>' + legenda + (credito ? ' <span class="credito">(' + credito + ')</span>' : '') + '</figcaption></figure><p></p>';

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

  // 5. Controle de Modos de Exibição (edit, split, preview)
  window.setEditorMode = function (mode) {
    currentMode = mode;
    var layout = document.getElementById('editor-main-layout');
    var paper = document.querySelector('.paper');
    var prevPane = document.getElementById('painel-preview');
    var btnEdit = document.getElementById('btn-mode-edit');
    var btnSplit = document.getElementById('btn-mode-split');
    var btnPrev = document.getElementById('btn-mode-preview');

    [btnEdit, btnSplit, btnPrev].forEach(function(b){ b?.classList.remove('is-active'); });

    if (mode === 'split') {
      btnSplit?.classList.add('is-active');
      if (paper) paper.style.display = 'block';
      if (prevPane) prevPane.style.display = 'flex';
      if (layout) layout.className = 'editor-layout editor-layout--split';
      triggerPreviewUpdate(true);
    } else if (mode === 'preview') {
      btnPrev?.classList.add('is-active');
      if (paper) paper.style.display = 'none';
      if (prevPane) prevPane.style.display = 'flex';
      if (layout) layout.className = 'editor-layout editor-layout--preview-only';
      triggerPreviewUpdate(true);
    } else {
      btnEdit?.classList.add('is-active');
      if (paper) paper.style.display = 'block';
      if (prevPane) prevPane.style.display = 'none';
      if (layout) layout.className = 'editor-layout';
    }
  };

  // 6. Seletor de Visão do Preview (Matéria, Card Capa, Card Editoria)
  window.setPreviewView = function (v) {
    currentView = v;
    ['tab-view-materia', 'tab-view-card-home', 'tab-view-card-cat'].forEach(function(id){
      document.getElementById(id)?.classList.remove('is-active');
    });
    if (v === 'materia') document.getElementById('tab-view-materia')?.classList.add('is-active');
    if (v === 'card_home') document.getElementById('tab-view-card-home')?.classList.add('is-active');
    if (v === 'card_categoria') document.getElementById('tab-view-card-cat')?.classList.add('is-active');
    triggerPreviewUpdate(true);
  };

  // 7. Seletor de Dispositivo
  window.setPreviewDevice = function (d) {
    currentDevice = d;
    var wrap = document.getElementById('preview-viewport-wrap');
    ['btn-dev-desktop', 'btn-dev-tablet', 'btn-dev-mobile'].forEach(function(id){
      document.getElementById(id)?.classList.remove('is-active');
    });
    if (d === 'desktop') { document.getElementById('btn-dev-desktop')?.classList.add('is-active'); if (wrap) wrap.className = 'preview-viewport-wrap device--desktop'; }
    if (d === 'tablet') { document.getElementById('btn-dev-tablet')?.classList.add('is-active'); if (wrap) wrap.className = 'preview-viewport-wrap device--tablet'; }
    if (d === 'mobile') { document.getElementById('btn-dev-mobile')?.classList.add('is-active'); if (wrap) wrap.className = 'preview-viewport-wrap device--mobile'; }
  };

  // 8. Atualização com Debounce de 600ms e Preservação da Rolagem
  function triggerPreviewUpdate(immediate) {
    if (currentMode === 'edit') return;
    clearTimeout(debounceTimer);
    if (immediate) {
      updateLivePreview();
    } else {
      debounceTimer = setTimeout(updateLivePreview, 600);
    }
    checkEditorialWarnings();
  }

  function updateLivePreview() {
    syncWysiwygToTextarea();
    var fd = new FormData(form);
    fd.set('view_mode', currentView);

    // Salva scroll anterior do iframe se acessível
    var prevScroll = 0;
    try {
      if (iframe && iframe.contentWindow) {
        prevScroll = iframe.contentWindow.scrollY || 0;
      }
    } catch(e) {}

    fetch(base + '/admin/preview.php', {
      method: 'POST',
      body: fd
    })
    .then(function(res){ return res.text(); })
    .then(function(html){
      if (iframe) {
        iframe.srcdoc = html;
        iframe.onload = function() {
          try {
            if (iframe.contentWindow && prevScroll > 0) {
              iframe.contentWindow.scrollTo(0, prevScroll);
            }
          } catch(e) {}
        };
      }
    })
    .catch(function(err){ console.error('Erro no live preview:', err); });
  }

  // 9. Avisos de Pendências de Publicação
  var CHECK_NOTAS_ABERTAS = <?= (int)$notas_abertas ?>;
  var CHECK_BLOQUEIA = <?= farol_checklist_bloqueia() ? 'true' : 'false' ?>;
  var CHECK_PODE_FORCAR = <?= can('checklist.ignorar') ? 'true' : 'false' ?>;
  var checklistBloqueios = [];

  function checklistPalavras(html) {
    var t = (html || '').replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' ').trim();
    return t === '' ? 0 : t.split(/\s+/).length;
  }

  function avaliarChecklist() {
    function val(n) { var el = form.querySelector('[name="' + n + '"]'); return el ? (el.value || '').trim() : ''; }
    var titulo = val('titulo'), capa = val('imagem_capa'), meta = val('meta_description').length;
    var palavras = checklistPalavras((form.querySelector('[name="conteudo"]') || {}).value);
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
      ['recomendado', !temCapa || val('legenda_capa') !== '', 'Legenda / descrição da capa'],
      ['recomendado', val('subtitulo') !== '', 'Subtítulo (linha fina)'],
      ['recomendado', titulo.length <= 110, 'Título com até 110 caracteres'],
      ['recomendado', meta >= 50 && meta <= 180, 'Descrição para buscas (50 a 180 caracteres)'],
      ['recomendado', val('meta_keywords') !== '', 'Palavras-chave']
    ];
  }

  function checkEditorialWarnings() {
    var itens = avaliarChecklist();
    var lista = document.getElementById('checklist-lista');
    var resumo = document.getElementById('checklist-resumo');
    var box = document.getElementById('box-avisos-pendencias');
    var pend = document.getElementById('pendencias-lista');
    var ok = 0, html = '';
    checklistBloqueios = [];
    itens.forEach(function (i) {
      if (i[1]) { ok++; } else if (i[0] === 'obrigatorio') { checklistBloqueios.push(i[2]); }
      var cor = i[1] ? '#15803d' : (i[0] === 'obrigatorio' ? '#b91c1c' : '#b45309');
      var marca = i[1] ? '✓' : (i[0] === 'obrigatorio' ? '✕' : '!');
      html += '<li style="display:flex;gap:8px;align-items:flex-start;color:' + (i[1] ? 'inherit' : cor) + '"><span style="font-weight:700;color:' + cor + ';width:14px;flex:none">' + marca + '</span><span>' + i[2] + (i[1] ? '' : (i[0] === 'obrigatorio' ? ' <em style="opacity:.7">(obrigatório)</em>' : '')) + '</span></li>';
    });
    if (lista) { lista.innerHTML = html; }
    if (resumo) { resumo.textContent = ok + '/' + itens.length; resumo.className = 'badge ' + (checklistBloqueios.length ? 'badge--bad' : 'badge--ok'); }
    if (box && pend) {
      if (checklistBloqueios.length) {
        box.style.display = 'flex';
        pend.innerHTML = checklistBloqueios.map(function (w) { return '<span class="warning-badge-pill">⚠️ ' + w + '</span>'; }).join('');
      } else { box.style.display = 'none'; pend.innerHTML = ''; }
    }
  }

  // Ao aprovar/agendar/publicar com pendências: a chefia pode ignorar; os demais salvam sem avançar o status
  form.addEventListener('submit', function (ev) {
    var sub = ev.submitter ? ev.submitter.value : '';
    if (['publicar', 'aprovado', 'agendado'].indexOf(sub) === -1) { return; }
    checkEditorialWarnings();
    if (!CHECK_BLOQUEIA || checklistBloqueios.length === 0) { return; }
    if (CHECK_PODE_FORCAR) {
      if (confirm('Há pendências obrigatórias:\n\n- ' + checklistBloqueios.join('\n- ') + '\n\nDeseja continuar mesmo assim? Isso ficará registrado na auditoria.')) {
        document.getElementById('forcar-checklist').value = '1';
      } else { ev.preventDefault(); }
    }
  });

  // Ouvintes de digitação para disparar preview
  ['input', 'change'].forEach(function(evt){
    form.addEventListener(evt, function(e){
      triggerPreviewUpdate(false);
    });
  });

  // Executa contagem e checagem inicial de avisos
  updateWordCount();
  checkEditorialWarnings();

  // Categoria -> chapéu da folha
  var cat = document.getElementById('campo-categoria');
  var eyebrow = document.getElementById('eyebrow-categoria');
  if (cat && eyebrow) {
    cat.addEventListener('change', function () {
      eyebrow.textContent = cat.options[cat.selectedIndex] ? cat.options[cat.selectedIndex].text.toUpperCase() : '';
    });
    if (!eyebrow.textContent.trim() && cat.options[cat.selectedIndex]) { eyebrow.textContent = cat.options[cat.selectedIndex].text.toUpperCase(); }
  }

  // Autor / tempo de leitura -> assinatura
  var aut = document.getElementById('campo-autor');
  function initials(n) { var p = n.trim().split(/\s+/); return ((p[0] || '?')[0] + (p.length > 1 ? p[p.length - 1][0] : '')).toUpperCase(); }
  if (aut) {
    aut.addEventListener('change', function () {
      var o = aut.options[aut.selectedIndex]; var n = o ? (o.getAttribute('data-nome') || '') : '';
      document.getElementById('byline-nome').textContent = n || 'autor não definido';
      document.getElementById('byline-avatar').textContent = n ? initials(n) : '·';
    });
  }

  // Capa -> pré-visualização
  var capa = document.getElementById('campo-capa'), img = document.getElementById('preview-capa'), vazio = document.getElementById('capa-vazia');
  function setCapa() {
    var v = capa.value.trim();
    if (!v) { img.hidden = true; vazio.hidden = false; return; }
    img.src = /^https?:\/\//i.test(v) ? v : base + '/' + v.replace(/^\/+/, '');
    img.hidden = false; vazio.hidden = true;
  }
  if (capa) { capa.addEventListener('input', setCapa); img.addEventListener('error', function () { img.hidden = true; vazio.hidden = false; }); }

  // Slug -> pré-visualização da URL e verificação de duplicidade / aviso
  var slug = document.getElementById('campo-slug');
  var slugOriginal = '<?= addslashes((string)$noticia['slug']) ?>';
  var noticiaStatus = '<?= addslashes((string)$noticia['status']) ?>';
  var noticiaId = <?= (int)$id ?>;
  var slugFeedback = document.getElementById('slug-feedback');
  var slugChangeWarning = document.getElementById('slug-change-warning');
  var slugTimer = null;

  function checkSlugAvailability(val) {
    if (!slugFeedback) return;
    if (!val) {
      slugFeedback.innerHTML = '';
      return;
    }
    fetch(base + '/admin/api-check-slug.php?slug=' + encodeURIComponent(val) + '&id=' + noticiaId)
      .then(function(res){ return res.json(); })
      .then(function(data){
        if (data.disponivel) {
          slugFeedback.innerHTML = '<span style="color:#059669;font-weight:600">✓ Slug disponível</span>';
        } else {
          slugFeedback.innerHTML = '<span style="color:#dc2626;font-weight:600">✕ Slug já está em uso por "' + (data.titulo || 'outra matéria') + '"</span>';
        }
      })
      .catch(function(){});
  }

  if (slug) {
    slug.addEventListener('input', function () {
      var val = slug.value.trim();
      document.getElementById('slug-preview').textContent = val;
      var seoSlug = document.getElementById('seo-preview-slug');
      if (seoSlug) seoSlug.textContent = val;

      if (slugChangeWarning && noticiaId > 0 && noticiaStatus === 'publicado') {
        slugChangeWarning.style.display = (val !== slugOriginal) ? 'block' : 'none';
      }

      clearTimeout(slugTimer);
      slugTimer = setTimeout(function(){ checkSlugAvailability(val); }, 400);
    });
  }

  // Posição na Homepage -> verificação de conflito / substituição
  window.checkHomepagePositionConflict = function() {
    var posSelect = document.getElementById('campo-posicao-home');
    var boxConflito = document.getElementById('box-conflito-posicao');
    var elTitulo = document.getElementById('titulo-materia-substituida');
    if (!posSelect || !boxConflito) return;

    var pos = posSelect.value;
    if (pos === 'nenhuma') {
      boxConflito.style.display = 'none';
      return;
    }

    fetch(base + '/admin/api-check-position.php?posicao=' + encodeURIComponent(pos) + '&id=' + noticiaId)
      .then(function(res){ return res.json(); })
      .then(function(data){
        if (data.ocupada) {
          boxConflito.style.display = 'block';
          if (elTitulo) elTitulo.textContent = '"' + data.titulo + '"';
        } else {
          boxConflito.style.display = 'none';
        }
      })
      .catch(function(){});
  };
  checkHomepagePositionConflict();

  // SEO & Redes Sociais -> Contadores e Snippet Google em Tempo Real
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
      countMeta.style.color = len > 155 ? '#dc2626' : 'inherit';
    }
  }

  if (metaDesc) { metaDesc.addEventListener('input', updateSeoSnippet); }
  if (campoTitulo) {
    campoTitulo.addEventListener('input', function(){
      updateSeoSnippet();
      // Sugere slug se campo slug estiver vazio
      if (slug && !slug.value.trim()) {
        var autoSlug = campoTitulo.value.toLowerCase()
          .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
          .replace(/[^a-z0-9]+/g, '-')
          .replace(/^-+|-+$/g, '');
        slug.value = autoSlug;
        document.getElementById('slug-preview').textContent = autoSlug;
        var seoSlug = document.getElementById('seo-preview-slug');
        if (seoSlug) seoSlug.textContent = autoSlug;
        checkSlugAvailability(autoSlug);
      }
    });
  }
  if (campoSubtitulo) { campoSubtitulo.addEventListener('input', updateSeoSnippet); }
  updateSeoSnippet();

  // Multi-seleção de autores discentes -> sincroniza Byline do editor
  var authorCheckboxes = document.querySelectorAll('.author-checkbox-item');
  function updateAuthorBylineFromCheckboxes() {
    var checkedNames = [];
    authorCheckboxes.forEach(function(cb){
      if (cb.checked) {
        var label = cb.closest('label');
        if (label) checkedNames.push(label.textContent.trim());
      }
    });
    var bylineNome = document.getElementById('byline-nome');
    var bylineAvatar = document.getElementById('byline-avatar');
    if (bylineNome) {
      bylineNome.textContent = checkedNames.length > 0 ? checkedNames.join(', ') : 'autor não definido';
    }
    if (bylineAvatar) {
      bylineAvatar.textContent = checkedNames.length > 0 ? initials(checkedNames[0]) : '·';
    }
  }
  authorCheckboxes.forEach(function(cb){
    cb.addEventListener('change', updateAuthorBylineFromCheckboxes);
  });
  if (authorCheckboxes.length > 0) {
    var hasChecked = Array.from(authorCheckboxes).some(function(cb){ return cb.checked; });
    if (hasChecked) updateAuthorBylineFromCheckboxes();
  }

  // Toggle de campo de agendamento de data/hora
  window.toggleAgendamentoField = function() {
    var st = document.getElementById('campo-status');
    var wrap = document.getElementById('wrap-agendamento');
    if (st && wrap) {
      wrap.style.display = (st.value === 'agendado') ? 'block' : 'none';
    }
  };

  // Diálogo e Notas Editoriais (Orientador-Redator)
  window.carregarNotasEditoriais = function() {
    if (noticiaId <= 0) return;
    fetch(base + '/admin/api-notes.php?noticia_id=' + noticiaId)
      .then(function(r){ return r.json(); })
      .then(function(res){
        var container = document.getElementById('lista-notas-editoriais');
        var badge = document.getElementById('notas-count-badge');
        if (!container || !res.sucesso) return;
        var notas = res.notas || [];
        if (badge) {
          badge.textContent = notas.length;
          badge.style.display = notas.length > 0 ? 'inline-block' : 'none';
        }
        if (notas.length === 0) {
          container.innerHTML = '<span class="muted text-sm">Nenhuma nota ou orientação registrada ainda.</span>';
          return;
        }
        container.innerHTML = notas.map(function(n){
          var isResolvido = parseInt(n.status_resolvido, 10) === 1;
          return '<div style="padding:8px;border-radius:4px;background:' + (isResolvido ? '#f3f4f6' : '#eff6ff') + ';border:1px solid ' + (isResolvido ? '#e5e7eb' : '#bfdbfe') + ';font-size:12px">' +
                 '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px">' +
                 '<strong>' + (n.autor_nome || 'Orientação') + '</strong>' +
                 '<button type="button" class="btn btn--sm" style="padding:1px 6px;font-size:10px" onclick="toggleNota(' + n.id + ')">' + (isResolvido ? '✓ Resolvido' : 'Marcar resolvido') + '</button>' +
                 '</div>' +
                 '<div style="' + (isResolvido ? 'text-decoration:line-through;color:#6b7280' : 'color:#1e3a8a') + '">' + n.texto + '</div>' +
                 '</div>';
        }).join('');
      })
      .catch(function(){});
  };

  window.adicionarNotaEditorial = function() {
    var txtEl = document.getElementById('novo-texto-nota');
    var txt = (txtEl ? txtEl.value.trim() : '');
    if (!txt || noticiaId <= 0) return;
    var fd = new FormData();
    fd.append('noticia_id', noticiaId);
    fd.append('action', 'add');
    fd.append('texto', txt);
    fd.append('csrf_token', csrf);
    fetch(base + '/admin/api-notes.php', { method: 'POST', body: fd })
      .then(function(r){ return r.json(); })
      .then(function(res){
        if (res.sucesso) {
          txtEl.value = '';
          carregarNotasEditoriais();
        }
      });
  };

  window.toggleNota = function(notaId) {
    var fd = new FormData();
    fd.append('noticia_id', noticiaId);
    fd.append('action', 'toggle');
    fd.append('nota_id', notaId);
    fd.append('csrf_token', csrf);
    fetch(base + '/admin/api-notes.php', { method: 'POST', body: fd })
      .then(function(r){ return r.json(); })
      .then(function(){ carregarNotasEditoriais(); });
  };
  carregarNotasEditoriais();

  // Autosave a cada 30 segundos e Heartbeat de Edição Simultânea
  var autoSaveTimer = null;
  var heartbeatTimer = null;
  var autosaveLabel = document.getElementById('autosave-label');
  var autosaveDot = document.querySelector('.autosave-dot');

  function triggerAutosave() {
    if (currentMode === 'preview') return;
    syncWysiwygToTextarea();
    var tit = (campoTitulo ? campoTitulo.value.trim() : '');
    if (!tit) return; // não salva sem título

    if (autosaveLabel) autosaveLabel.textContent = 'Salvando...';
    if (autosaveDot) autosaveDot.style.background = '#f59e0b';

    var fd = new FormData(form);
    fd.append('action', 'autosave');
    fd.append('id', noticiaId);

    fetch(base + '/admin/api-autosave.php', {
      method: 'POST',
      body: fd
    })
    .then(function(r){ return r.json(); })
    .then(function(res){
      if (res.sucesso) {
        if (autosaveLabel) autosaveLabel.textContent = 'Salvo às ' + res.salvo_em;
        if (autosaveDot) autosaveDot.style.background = '#10b981';
        if (noticiaId === 0 && res.id) {
          noticiaId = res.id;
          form.querySelector('[name=id]').value = res.id;
        }
      } else if (res.conflito) {
        if (autosaveLabel) autosaveLabel.textContent = 'Conflito de edição!';
        if (autosaveDot) autosaveDot.style.background = '#ef4444';
        alert('Atenção: ' + res.erro);
      }
    })
    .catch(function(){
      if (autosaveLabel) autosaveLabel.textContent = 'Erro ao salvar';
      if (autosaveDot) autosaveDot.style.background = '#ef4444';
    });
  }

  function runHeartbeat() {
    if (noticiaId <= 0) return;
    var fd = new FormData();
    fd.append('action', 'heartbeat');
    fd.append('id', noticiaId);
    fd.append('csrf_token', csrf);
    fetch(base + '/admin/api-autosave.php', { method: 'POST', body: fd })
      .then(function(r){ return r.json(); })
      .then(function(res){
        if (res.bloqueado) {
          alert('⚠️ Atenção: Esta matéria está sendo editada simultaneamente por ' + res.editor_nome + '. Tenha cuidado para não sobrescrever alterações.');
        }
      })
      .catch(function(){});
  }

  // Inicia ciclos de Autosave (30s) e Heartbeat (20s)
  autoSaveTimer = setInterval(triggerAutosave, 30000);
  if (noticiaId > 0) {
    heartbeatTimer = setInterval(runHeartbeat, 20000);
    runHeartbeat();
  }

  // Libera lock ao descarregar a página
  window.addEventListener('beforeunload', function(){
    if (noticiaId > 0) {
      var fd = new FormData();
      fd.append('action', 'release');
      fd.append('id', noticiaId);
      fd.append('csrf_token', csrf);
      navigator.sendBeacon(base + '/admin/api-autosave.php', fd);
    }
  });

  // Atalhos de teclado globais no Editor
  document.addEventListener('keydown', function(e) {
    // Ctrl+S / Cmd+S: Salvar rápido (rascunho ou formulário)
    if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) {
      e.preventDefault();
      triggerAutosave();
      return;
    }
    // Ctrl+P / Cmd+P: Alternar preview
    if ((e.ctrlKey || e.metaKey) && (e.key === 'p' || e.key === 'P')) {
      e.preventDefault();
      if (currentMode === 'edit') setEditorMode('split');
      else if (currentMode === 'split') setEditorMode('preview');
      else setEditorMode('edit');
      return;
    }
  });

  // Garante sincronização final no submit
  form.addEventListener('submit', function () {
    syncWysiwygToTextarea();
  });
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
      var wysiwyg = document.getElementById('wysiwyg-editor');
      var htmlTa  = document.getElementById('corpo-materia-html');
      var paragrafos = item.texto.split(/\n{2,}/).map(function (p) {
        return '<p>' + esc(p.trim()).replace(/\n/g, '<br>') + '</p>';
      }).join('\n');
      if (wysiwyg) {
        wysiwyg.innerHTML = paragrafos;
        wysiwyg.dispatchEvent(new Event('input', { bubbles: true }));
      }
      if (htmlTa) {
        htmlTa.value = paragrafos;
        htmlTa.dispatchEvent(new Event('input', { bubbles: true }));
      }
      if (typeof updateWordCount === 'function') updateWordCount();
      if (typeof triggerPreviewUpdate === 'function') triggerPreviewUpdate(true);
    }

    fecharInline(campo);
    if (window.farolToast) window.farolToast('✨ Melhoria aplicada!');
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
    var corpoAtual  = wysiwyg ? (wysiwyg.innerText || wysiwyg.textContent || '').trim() : '';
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
