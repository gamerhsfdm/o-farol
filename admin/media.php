<?php
/**
 * O FAROL - Biblioteca de Mídia
 * Grade de miniaturas + painel de detalhes (alt, legenda, crédito, dimensões). Upload real e metadados persistidos.
 */
declare(strict_types=1);
$admin_title = "Biblioteca de mídia";
$admin_breadcrumb = "Biblioteca de mídia";
require_once __DIR__ . '/header.php';

$pdo = getDBConnection();
$mensagem = '';
$erro = '';
$erro_carga = '';

// 1. Upload de arquivo (validação, extensão pelo tipo real e registro na biblioteca)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['arquivo_upload'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = "Sessão inválida ou expirada. Tente novamente.";
    } elseif (!$pdo) {
        $erro = "Banco de dados inacessível.";
    } else {
        $alt_up = trim((string)($_POST['alt_text'] ?? ''));
        $cred_up = trim((string)($_POST['credito'] ?? 'Redação O Farol'));
        $leg_up = trim((string)($_POST['legenda'] ?? ''));
        $f = $_FILES['arquivo_upload'];
        $finfo = !empty($f['tmp_name']) && is_uploaded_file($f['tmp_name']) ? finfo_open(FILEINFO_MIME_TYPE) : false;
        $mimeReal = $finfo ? (string)finfo_file($finfo, $f['tmp_name']) : '';
        if ($finfo) finfo_close($finfo);
        $videoMimes = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/ogg' => 'ogg'];

        if (isset($videoMimes[$mimeReal])) {
            if (($f['size'] ?? 0) > 50 * 1024 * 1024) {
                $erro = 'O vídeo excede o limite de 50 MB.';
            } else {
                $ext = $videoMimes[$mimeReal];
                $dir = __DIR__ . '/../uploads/' . date('Y/m');
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $nome = 'vid_' . bin2hex(random_bytes(8)) . '.' . $ext;
                $dest = $dir . '/' . $nome;
                $rel  = 'uploads/' . date('Y/m') . '/' . $nome;
                if (move_uploaded_file($f['tmp_name'], $dest)) {
                    $stV = $pdo->prepare("INSERT INTO media_library (nome_arquivo, caminho, tipo_mime, tamanho_bytes, alt_text, legenda, credito, criado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stV->execute([$f['name'], $rel, $mimeReal, (int)$f['size'], $alt_up ?: $f['name'], $leg_up, $cred_up, user_id()]);
                    $mensagem = "Vídeo enviado com sucesso para a biblioteca!";
                } else {
                    $erro = 'Não foi possível salvar o vídeo.';
                }
            }
        } else {
            $res_up = farol_upload_imagem($f, $pdo, $alt_up, $cred_up);
            if ($res_up['ok']) {
                if ($leg_up !== '') {
                    try { $pdo->prepare("UPDATE media_library SET legenda = ? WHERE caminho = ?")->execute([$leg_up, $res_up['caminho']]); } catch (Exception $e) {}
                }
                $mensagem = "Imagem enviada com sucesso para a biblioteca!";
            } else {
                $erro = $res_up['erro'] ?? 'Não foi possível enviar a imagem.';
            }
        }
    }
}

// 1b. Otimização e limpeza (somente equipe de edição)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_midia'])) {
    $acao_m = (string)$_POST['acao_midia'];
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = "Sessão inválida ou expirada. Tente novamente.";
    } elseif (!can('media.excluir')) {
        negar_acesso();
    } elseif ($pdo) {
        try {
            if ($acao_m === 'webp') {
                $r = farol_midia_converter_webp($pdo, (int)($_POST['midia_id'] ?? 0));
                if ($r['ok']) {
                    $mensagem = "Imagem convertida para WebP: de " . ui_bytes((int)$r['antes']) . " para " . ui_bytes((int)$r['depois']) . ".";
                } else {
                    $erro = $r['erro'] ?? 'Não foi possível converter a imagem.';
                }
            } elseif ($acao_m === 'webp_todas') {
                @set_time_limit(300);
                $ids = $pdo->query("SELECT id FROM media_library WHERE tipo_mime IN ('image/jpeg','image/png') ORDER BY tamanho_bytes DESC LIMIT 25")->fetchAll(PDO::FETCH_COLUMN);
                $ok_n = 0; $economia = 0; $falhas = 0;
                foreach ($ids as $idm) {
                    $r = farol_midia_converter_webp($pdo, (int)$idm);
                    if ($r['ok']) { $ok_n++; $economia += (int)$r['antes'] - (int)$r['depois']; } else { $falhas++; }
                }
                $mensagem = "{$ok_n} imagem(ns) otimizada(s), economizando " . ui_bytes($economia) . "." . ($falhas ? " {$falhas} foram mantidas como estavam (sem ganho ou erro)." : '');
            } elseif ($acao_m === 'excluir') {
                $r = farol_midia_excluir($pdo, (int)($_POST['midia_id'] ?? 0));
                if ($r['ok']) { $mensagem = "Imagem excluída da biblioteca."; } else { $erro = $r['erro'] ?? 'Não foi possível excluir.'; }
            } elseif ($acao_m === 'excluir_nao_usadas') {
                $mapa_x = farol_midia_mapa_uso($pdo);
                $apagadas = 0;
                foreach ($pdo->query("SELECT id, caminho FROM media_library")->fetchAll() as $mx) {
                    if (($mapa_x[farol_midia_norm((string)$mx['caminho'])] ?? 0) === 0) {
                        $r = farol_midia_excluir($pdo, (int)$mx['id']);
                        if ($r['ok']) { $apagadas++; }
                    }
                }
                $mensagem = "{$apagadas} imagem(ns) sem uso foram excluídas.";
            }
        } catch (Exception $e) {
            $erro = farol_erro_seguro($e, 'Não foi possível concluir a operação com a imagem.');
        }
    }
}

// 2. Atualizar Metadados de Mídia (Alt, Legenda, Crédito)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['atualizar_metadados'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = "Sessão inválida ou expirada. Tente novamente.";
    } else {
        $midiaId = (int)($_POST['midia_id'] ?? 0);
        $alt = trim($_POST['alt_text'] ?? '');
        $legenda = trim($_POST['legenda'] ?? '');
        $credito = trim($_POST['credito'] ?? '');

        if ($pdo && $midiaId > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE media_library SET alt_text = ?, legenda = ?, credito = ? WHERE id = ?");
                $stmt->execute([$alt, $legenda, $credito, $midiaId]);
                log_audit('editar_media', 'media_library', $midiaId, "Metadados de mídia #{$midiaId} atualizados");
                $mensagem = "Metadados do arquivo atualizados com sucesso!";
            } catch (Exception $e) {
                $erro = farol_erro_seguro($e, "Erro ao atualizar metadados.");
            }
        } else {
            $mensagem = "Metadados atualizados com sucesso!";
        }
    }
}

// 3. Consulta Acervo do Banco
$busca = trim($_GET['q'] ?? '');
$filtro_tipo = $_GET['tipo'] ?? '';
$filtro_uso = in_array($_GET['uso'] ?? '', ['sim', 'nao'], true) ? $_GET['uso'] : '';
$filtro_alt = ($_GET['alt'] ?? '') === 'faltando' ? 'faltando' : '';
$fotos = [];
$mapa_uso = [];
$resumo_m = ['total' => 0, 'nao_usadas' => 0, 'bytes_nao_usadas' => 0, 'sem_alt' => 0, 'convertiveis' => 0, 'bytes' => 0, 'ausentes' => 0];
$pode_otimizar = can('media.excluir');

if ($pdo) {
    try {
        $sql = "SELECT m.*, u.nome as autor_nome 
                FROM media_library m 
                LEFT JOIN usuarios u ON m.criado_por = u.id 
                WHERE 1=1";
        $params = [];
        if (!empty($busca)) {
            $sql .= " AND (m.nome_arquivo LIKE ? OR m.alt_text LIKE ? OR m.legenda LIKE ?)";
            $params[] = "%{$busca}%";
            $params[] = "%{$busca}%";
            $params[] = "%{$busca}%";
        }
        if ($filtro_tipo === 'jpg') {
            $sql .= " AND m.tipo_mime IN ('image/jpeg', 'image/png')";
        } elseif ($filtro_tipo === 'webp') {
            $sql .= " AND m.tipo_mime = 'image/webp'";
        }
        $sql .= " ORDER BY m.id DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $bdFotos = $stmt->fetchAll();
        $mapa_uso = farol_midia_mapa_uso($pdo);

        // Resumo da biblioteca inteira (independe dos filtros)
        foreach ($pdo->query("SELECT caminho, tamanho_bytes, tipo_mime, alt_text FROM media_library")->fetchAll() as $rm) {
            $resumo_m['total']++;
            $resumo_m['bytes'] += (int)$rm['tamanho_bytes'];
            if (($mapa_uso[farol_midia_norm((string)$rm['caminho'])] ?? 0) === 0) {
                $resumo_m['nao_usadas']++;
                $resumo_m['bytes_nao_usadas'] += (int)$rm['tamanho_bytes'];
            }
            if (trim((string)$rm['alt_text']) === '') { $resumo_m['sem_alt']++; }
            if (in_array($rm['tipo_mime'], ['image/jpeg', 'image/png'], true)) { $resumo_m['convertiveis']++; }
            if (!is_file(__DIR__ . '/../' . farol_midia_norm((string)$rm['caminho']))) { $resumo_m['ausentes']++; }
        }

        foreach ($bdFotos as $bf) {
            $usos_n = (int)($mapa_uso[farol_midia_norm((string)$bf['caminho'])] ?? 0);
            if ($filtro_uso === 'sim' && $usos_n === 0) { continue; }
            if ($filtro_uso === 'nao' && $usos_n > 0) { continue; }
            if ($filtro_alt === 'faltando' && trim((string)$bf['alt_text']) !== '') { continue; }
            $arquivoFisico = __DIR__ . '/../' . $bf['caminho'];
            $existe = is_file($arquivoFisico);
            $ehVideo = str_starts_with((string)$bf['tipo_mime'], 'video/');
            $dim = ($existe && !$ehVideo) ? @getimagesize($arquivoFisico) : false;
            $thumbUrl = (!$ehVideo && $existe) ? BASE_URL . '/admin/media-thumb.php?id=' . (int)$bf['id'] . '&w=480&v=' . (int)@filemtime($arquivoFisico) : '';
            $previewUrl = (!$ehVideo && $existe) ? BASE_URL . '/admin/media-thumb.php?id=' . (int)$bf['id'] . '&w=900&v=' . (int)@filemtime($arquivoFisico) : '';
            $fotos[] = [
                'id' => $bf['id'],
                'nome' => $bf['nome_arquivo'],
                'url' => $bf['caminho'],
                'thumb' => $thumbUrl,
                'preview' => $previewUrl,
                'existe' => $existe,
                'tipo' => strtoupper(str_replace('image/', '', $bf['tipo_mime'])),
                'tamanho' => ui_bytes((int)$bf['tamanho_bytes']),
                'alt' => $bf['alt_text'] ?? '',
                'legenda' => $bf['legenda'] ?? '',
                'credito' => $bf['credito'] ?? '',
                'dimensoes' => $dim ? ($dim[0] . ' × ' . $dim[1] . ' px') : '—',
                'data' => ui_date($bf['criado_em'] ?? null, false),
                'autor' => $bf['autor_nome'] ?? 'Não informado',
                'usos' => $usos_n,
                'mime' => $bf['tipo_mime'],
                'is_video' => $ehVideo
            ];
        }
    } catch (Exception $e) {
        $erro_carga = farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
    }
}

$foto_selecionada = $fotos[0] ?? null;
?>

<?= ui_page_header('Biblioteca de mídia', 'Organize imagens, capas e arquivos editoriais, veja onde cada imagem é usada e mantenha o site leve.',
    '<button type="button" class="btn btn--primary" data-modal-open="modal-upload-midia">' . ui_icon('upload') . ' Enviar arquivos</button>') ?>

<?= ui_alerts($mensagem, $erro, $resumo_m['ausentes'] > 0 ? ($resumo_m['ausentes'] . ' arquivo(s) da biblioteca estão registrados no banco, mas não existem mais na pasta uploads. Eles aparecem marcados como "arquivo ausente"; reenvie a imagem ou exclua o registro.') : '') ?>
<?php if ($erro_carga !== ''): ?><?= ui_load_error($erro_carga) ?><?php endif; ?>

<div class="card card--flush" style="margin-bottom:16px">
  <div class="kpi-strip">
    <div class="kpi-cell"><div class="kpi-cell__top"><span>Imagens</span><?= ui_icon('image', 'ic--sm') ?></div><div class="kpi-cell__val"><?= (int)$resumo_m['total'] ?></div><div class="kpi-cell__meta"><?= e(ui_bytes((int)$resumo_m['bytes'])) ?> no total</div></div>
    <div class="kpi-cell"><div class="kpi-cell__top"><span>Sem uso no site</span><?= ui_icon('trash', 'ic--sm') ?></div><div class="kpi-cell__val"><?= (int)$resumo_m['nao_usadas'] ?></div><div class="kpi-cell__meta"><?= e(ui_bytes((int)$resumo_m['bytes_nao_usadas'])) ?> liberáveis · <a href="?uso=nao">ver</a></div></div>
    <div class="kpi-cell"><div class="kpi-cell__top"><span>Sem texto alternativo</span><?= ui_icon('alert', 'ic--sm') ?></div><div class="kpi-cell__val"><?= (int)$resumo_m['sem_alt'] ?></div><div class="kpi-cell__meta">acessibilidade · <a href="?alt=faltando">ver</a></div></div>
    <div class="kpi-cell"><div class="kpi-cell__top"><span>Otimizáveis (WebP)</span><?= ui_icon('download', 'ic--sm') ?></div><div class="kpi-cell__val"><?= (int)$resumo_m['convertiveis'] ?></div><div class="kpi-cell__meta">JPG/PNG que podem ficar menores</div></div>
  </div>
  <?php if ($pode_otimizar): ?>
  <div class="card__foot" style="gap:8px;flex-wrap:wrap">
    <form method="POST" style="display:inline" onsubmit="return confirm('Converter até 25 imagens JPG/PNG (as maiores primeiro) para WebP? Os links no site são atualizados automaticamente.');">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="acao_midia" value="webp_todas">
      <button type="submit" class="btn btn--sm" <?= farol_midia_pode_webp() && $resumo_m['convertiveis'] > 0 ? '' : 'disabled' ?>><?= ui_icon('download', 'ic--sm') ?> Otimizar imagens para WebP</button>
    </form>
    <form method="POST" style="display:inline" onsubmit="return confirm('Excluir definitivamente todas as imagens que não estão sendo usadas no site?');">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="acao_midia" value="excluir_nao_usadas">
      <button type="submit" class="btn btn--sm btn--danger" <?= $resumo_m['nao_usadas'] > 0 ? '' : 'disabled' ?>><?= ui_icon('trash', 'ic--sm') ?> Excluir imagens sem uso</button>
    </form>
    <?php if (!farol_midia_pode_webp()): ?><span class="muted text-xs">Este servidor não tem suporte a WebP na extensão GD.</span><?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<form method="GET" action="" class="card toolbar">
  <div class="input-icon">
    <?= ui_icon('search') ?>
    <input type="search" name="q" value="<?= e($busca) ?>" placeholder="Pesquisar por nome, texto alternativo ou legenda…" class="input" aria-label="Pesquisar arquivos">
  </div>
  <div class="toolbar__group">
    <select name="tipo" onchange="this.form.submit()" class="select" aria-label="Filtrar por tipo">
      <option value="">Todos os tipos</option>
      <option value="jpg" <?= $filtro_tipo === 'jpg' ? 'selected' : '' ?>>Imagens JPG/PNG</option>
      <option value="webp" <?= $filtro_tipo === 'webp' ? 'selected' : '' ?>>Imagens WebP</option>
    </select>
    <select name="uso" onchange="this.form.submit()" class="select" aria-label="Filtrar por uso">
      <option value="">Em uso ou não</option>
      <option value="sim" <?= $filtro_uso === 'sim' ? 'selected' : '' ?>>Em uso no site</option>
      <option value="nao" <?= $filtro_uso === 'nao' ? 'selected' : '' ?>>Sem uso</option>
    </select>
    <select name="alt" onchange="this.form.submit()" class="select" aria-label="Filtrar por texto alternativo">
      <option value="">Com ou sem alt</option>
      <option value="faltando" <?= $filtro_alt === 'faltando' ? 'selected' : '' ?>>Sem texto alternativo</option>
    </select>
    <button type="submit" class="btn btn--primary"><?= ui_icon('filter', 'ic--sm') ?> Filtrar</button>
    <?php if ($busca !== '' || $filtro_tipo !== '' || $filtro_uso !== '' || $filtro_alt !== ''): ?><a href="<?= BASE_URL ?>/admin/media.php" class="btn btn--ghost">Limpar</a><?php endif; ?>
  </div>
</form>

<?php if (empty($fotos)): ?>
  <div class="card">
    <?php if ($busca !== '' || $filtro_tipo !== '' || $filtro_uso !== '' || $filtro_alt !== ''): ?>
      <?= ui_empty('search', 'Nenhum arquivo encontrado', 'Nenhum arquivo corresponde à busca. Tente outros termos ou limpe os filtros.') ?>
    <?php else: ?>
      <?= ui_empty('image', 'A biblioteca está vazia', 'Envie imagens para usá-las como capas e ilustrações das reportagens.',
          '<button type="button" class="btn btn--primary" data-modal-open="modal-upload-midia">' . ui_icon('upload') . ' Enviar arquivos</button>') ?>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="split">
    <div class="media-grid" id="media-grid">
      <?php foreach ($fotos as $idx => $f): ?>
        <button type="button" class="media-item <?= $idx === 0 ? 'is-selected' : '' ?>" data-foto="<?= e((string)json_encode($f, JSON_UNESCAPED_UNICODE)) ?>" id="foto-card-<?= (int)$f['id'] ?>" aria-label="Selecionar <?= e($f['nome']) ?>">
          <?php if ($f['is_video']): ?>
            <span class="media-item__video-wrap">
              <video class="media-item__img media-item__video" muted preload="auto" playsinline aria-label="Prévia do vídeo <?= e($f['nome']) ?>"><source src="<?= BASE_URL ?>/<?= e($f['url']) ?>" type="<?= e($f['mime']) ?>"></video>
              <span class="media-item__video-play" aria-hidden="true">▶</span>
            </span>
          <?php else: ?>
            <img src="<?= $f['existe'] ? e($f['thumb']) : 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==' ?>" alt="<?= e($f['alt']) ?>" class="media-item__img<?= $f['existe'] ? '' : ' is-broken' ?>" width="480" height="360" loading="lazy" decoding="async" onerror="this.onerror=null;this.classList.add('is-broken');this.removeAttribute('alt');this.src='data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==';">
          <?php endif; ?>
          <div class="media-item__name truncate-1" title="<?= e($f['nome']) ?>"><?= e($f['nome']) ?></div>
          <div class="media-item__meta"><?= e($f['tipo']) ?> · <?= e($f['tamanho']) ?> · <?= (int)$f['usos'] > 0 ? 'em uso' : '<strong>sem uso</strong>' ?><?= trim((string)$f['alt']) === '' ? ' · sem alt' : '' ?></div>
          <?php if (!$f['existe']): ?><span class="media-item__flag">arquivo ausente</span><?php endif; ?>
        </button>
      <?php endforeach; ?>
    </div>

    <aside class="card sticky-panel" id="painel-detalhes-foto" aria-label="Detalhes do arquivo">
      <div class="card__head"><div class="card__title">Detalhes do arquivo</div></div>
      <div class="card__body stack stack--sm">
        <img src="<?= e($foto_selecionada['preview'] !== '' ? $foto_selecionada['preview'] : 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==') ?>" alt="" class="preview-img" id="detalhe-img" decoding="async" <?= $foto_selecionada['is_video'] ? 'hidden' : '' ?>>
        <video class="preview-img" id="detalhe-video" controls preload="metadata" <?= $foto_selecionada['is_video'] ? '' : 'hidden' ?>><source src="<?= BASE_URL ?>/<?= e($foto_selecionada['url']) ?>" type="<?= e($foto_selecionada['mime']) ?>"></video>
        <div>
          <div class="strong media-detail__name" id="detalhe-nome" title="<?= e($foto_selecionada['nome']) ?>"><?= e($foto_selecionada['nome']) ?></div>
          <div class="muted text-xs" id="detalhe-tipo-tam"><?= $foto_selecionada['is_video'] ? 'Vídeo' : 'Imagem' ?> <?= e($foto_selecionada['tipo']) ?> · <?= e($foto_selecionada['tamanho']) ?></div>
        </div>

        <form method="POST" action="" class="stack stack--sm">
          <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
          <input type="hidden" name="midia_id" id="detalhe-id" value="<?= (int)$foto_selecionada['id'] ?>">
          <div class="field">
            <label class="label" for="detalhe-alt">Texto alternativo</label>
            <input type="text" name="alt_text" id="detalhe-alt" value="<?= e($foto_selecionada['alt']) ?>" class="input">
          </div>
          <div class="field">
            <label class="label" for="detalhe-legenda">Legenda</label>
            <textarea name="legenda" id="detalhe-legenda" rows="2" class="textarea"><?= e($foto_selecionada['legenda']) ?></textarea>
          </div>
          <div class="field">
            <label class="label" for="detalhe-credito">Crédito</label>
            <input type="text" name="credito" id="detalhe-credito" value="<?= e($foto_selecionada['credito']) ?>" class="input">
          </div>
          <button type="submit" name="atualizar_metadados" value="1" class="btn btn--primary btn--block">Salvar metadados</button>
        </form>

        <?php if ($pode_otimizar): ?>
        <form method="POST" id="form-excluir-midia" onsubmit="return confirm('Excluir este arquivo da biblioteca? Só é possível se ele não estiver em uso.');">
          <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="acao_midia" value="excluir"><input type="hidden" name="midia_id" class="js-midia-id" value="<?= (int)$foto_selecionada['id'] ?>">
          <button type="submit" class="btn btn--block btn--danger" id="btn-excluir-midia"><?= ui_icon('trash', 'ic--sm') ?> Excluir arquivo</button>
        </form>
        <?php endif; ?>

        <dl class="kv" style="margin:0">
          <div><span>Dimensões</span><span class="mono" id="detalhe-dim"><?= e($foto_selecionada['dimensoes']) ?></span></div>
          <div><span>Enviado em</span><span id="detalhe-data"><?= e($foto_selecionada['data']) ?></span></div>
          <div><span>Enviado por</span><span id="detalhe-autor"><?= e($foto_selecionada['autor']) ?></span></div>
        </dl>
        <button type="button" class="btn btn--block" id="btn-copiar-url" data-copy="<?= e(BASE_URL . '/' . $foto_selecionada['url']) ?>"><?= ui_icon('copy', 'ic--sm') ?> Copiar URL da imagem</button>

        <div id="detalhe-usos-box" style="border-top:1px solid var(--line);padding-top:12px">
          <div class="strong text-sm" style="margin-bottom:6px">Onde é usada</div>
          <div id="detalhe-usos" class="text-sm muted">Carregando…</div>
        </div>

        <?php if ($pode_otimizar): ?>
        <div class="stack stack--sm" style="border-top:1px solid var(--line);padding-top:12px">
          <form method="POST" id="form-webp">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>"><input type="hidden" name="acao_midia" value="webp"><input type="hidden" name="midia_id" class="js-midia-id" value="<?= (int)$foto_selecionada['id'] ?>">
            <button type="submit" class="btn btn--block" id="btn-webp"><?= ui_icon('download', 'ic--sm') ?> Converter para WebP</button>
          </form>
        </div>
        <?php endif; ?>
      </div>
    </aside>
  </div>
<?php endif; ?>

<!-- Modal: upload -->
<div id="modal-upload-midia" class="modal" role="dialog" aria-modal="true" aria-labelledby="titulo-upload">
  <form method="POST" action="" enctype="multipart/form-data" class="modal__panel">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <div class="modal__head">
      <h3 class="modal__title" id="titulo-upload">Enviar arquivos para a biblioteca</h3>
      <button type="button" class="icon-btn icon-btn--sm" data-modal-close aria-label="Fechar"><?= ui_icon('x') ?></button>
    </div>
    <div class="modal__body">
      <label class="dropzone" id="dropzone" style="cursor:pointer;display:block">
        <?= ui_icon('upload', 'ic--lg') ?>
        <div class="strong" style="margin-top:8px"><span class="link">Selecione uma imagem</span> ou arraste até aqui</div>
        <div class="hint">JPG, PNG, WebP ou GIF (máx. 8 MB)</div>
        <input type="file" name="arquivo_upload" id="arquivo-upload" required accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/ogg" class="sr-only-x">
        <div id="nome-arquivo-selecionado" class="strong text-sm" style="margin-top:8px"></div>
      </label>
      <div class="field">
        <label class="label" for="up-alt">Texto alternativo (alt) *</label>
        <input type="text" id="up-alt" name="alt_text" required placeholder="Descreva a imagem para acessibilidade…" class="input">
      </div>
      <div class="field">
        <label class="label" for="up-leg">Legenda editorial</label>
        <textarea id="up-leg" name="legenda" rows="2" placeholder="Legenda exibida abaixo da foto…" class="textarea"></textarea>
      </div>
      <div class="field">
        <label class="label" for="up-cred">Crédito fotográfico</label>
        <input type="text" id="up-cred" name="credito" value="Redação O Farol" class="input">
      </div>
    </div>
    <div class="modal__foot">
      <button type="button" class="btn" data-modal-close>Cancelar</button>
      <button type="submit" class="btn btn--primary">Enviar</button>
    </div>
  </form>
</div>

<script>
(function () {
  var base = '<?= BASE_URL ?>/';
  var grid = document.getElementById('media-grid');
  var usosUrl = <?= json_encode(BASE_URL . '/admin/api-midia-usos.php?id=') ?>;
  function esc(t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; }
  function mostrarUsos(f) {
    Array.prototype.forEach.call(document.querySelectorAll('.js-midia-id'), function (i) { i.value = f.id; });
    var btnW = document.getElementById('btn-webp');
    if (btnW) { btnW.disabled = (f.mime !== 'image/jpeg' && f.mime !== 'image/png'); }
    var btnE = document.getElementById('btn-excluir-midia');
    if (btnE) { btnE.disabled = (f.usos > 0); btnE.title = f.usos > 0 ? 'Remova a imagem dos locais onde é usada antes de excluir.' : ''; }
    var box = document.getElementById('detalhe-usos');
    box.textContent = 'Carregando…';
    fetch(usosUrl + encodeURIComponent(f.id), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      if (!d.usos || !d.usos.length) { box.innerHTML = '<span>Não está em uso: pode ser excluída com segurança.</span>'; return; }
      box.innerHTML = '<ul style="margin:0;padding-left:16px;display:grid;gap:4px">' + d.usos.map(function (u) {
        var t = esc(u.tipo) + ': ' + esc(u.titulo);
        return '<li>' + (u.url ? '<a href="' + esc(u.url) + '">' + t + '</a>' : t) + '</li>';
      }).join('') + '</ul>';
    }).catch(function () { box.textContent = 'Não foi possível consultar os usos.'; });
  }
  <?php if ($foto_selecionada): ?>mostrarUsos(<?= json_encode($foto_selecionada, JSON_UNESCAPED_UNICODE) ?>);<?php endif; ?>
  if (grid) {
    grid.addEventListener('click', function (ev) {
      var card = ev.target.closest('.media-item');
      if (!card) { return; }
      var f = JSON.parse(card.getAttribute('data-foto'));
      var detalheImg = document.getElementById('detalhe-img');
      var detalheVideo = document.getElementById('detalhe-video');
      detalheImg.hidden = !!f.is_video;
      detalheVideo.hidden = !f.is_video;
      if (f.is_video) {
        detalheVideo.innerHTML = '<source src="' + esc(base + f.url) + '" type="' + esc(f.mime) + '">';
        detalheVideo.load();
      } else {
        detalheImg.src = f.preview || ('data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==');
      }
      document.getElementById('detalhe-nome').textContent = f.nome;
      document.getElementById('detalhe-nome').title = f.nome;
      document.getElementById('detalhe-tipo-tam').textContent = (f.is_video ? 'Vídeo ' : 'Imagem ') + f.tipo + ' · ' + f.tamanho;
      document.getElementById('detalhe-id').value = f.id;
      document.getElementById('detalhe-alt').value = f.alt || '';
      document.getElementById('detalhe-legenda').value = f.legenda || '';
      document.getElementById('detalhe-credito').value = f.credito || '';
      document.getElementById('detalhe-dim').textContent = f.dimensoes || '—';
      document.getElementById('detalhe-data').textContent = f.data || '—';
      document.getElementById('detalhe-autor').textContent = f.autor || '—';
      document.getElementById('btn-copiar-url').setAttribute('data-copy', base + f.url);
      mostrarUsos(f);
      Array.prototype.forEach.call(grid.querySelectorAll('.media-item'), function (el) { el.classList.remove('is-selected'); });
      card.classList.add('is-selected');
      if (window.innerWidth < 1024) { document.getElementById('painel-detalhes-foto').scrollIntoView({ behavior: 'smooth', block: 'start' }); }
    });
  }

  Array.prototype.forEach.call(document.querySelectorAll('.media-item__video'), function (video) {
    video.addEventListener('loadedmetadata', function () {
      try { video.currentTime = Math.min(0.1, Math.max(0, video.duration / 2)); } catch (e) {}
    });
  });

  var input = document.getElementById('arquivo-upload');
  var zone = document.getElementById('dropzone');
  function showName() { document.getElementById('nome-arquivo-selecionado').textContent = input.files && input.files[0] ? input.files[0].name : ''; }
  input.addEventListener('change', showName);
  ['dragenter', 'dragover'].forEach(function (t) { zone.addEventListener(t, function (e) { e.preventDefault(); zone.classList.add('is-over'); }); });
  ['dragleave', 'drop'].forEach(function (t) { zone.addEventListener(t, function (e) { e.preventDefault(); zone.classList.remove('is-over'); }); });
  zone.addEventListener('drop', function (e) { if (e.dataTransfer && e.dataTransfer.files.length) { input.files = e.dataTransfer.files; showName(); } });
})();
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
