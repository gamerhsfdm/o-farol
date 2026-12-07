<?php
/**
 * O FAROL - Shell do Painel Administrativo (sidebar + topbar)
 * Cada página define $admin_title (e opcionalmente $admin_breadcrumb) antes de incluir este arquivo.
 */
declare(strict_types=1);

// Mantém a saída em buffer: páginas que chamam header("Location: ...") depois de incluir
// este arquivo (ex.: history.php, pautas.php) continuam podendo redirecionar.
ob_start();

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/ui.php';

require_login();
farol_garantir_schema();
$user = get_logged_user();
$current_page = basename($_SERVER['PHP_SELF'] ?? 'dashboard.php');

// Permissão por página (matriz em includes/permissions.php)
$perm_pagina = farol_permissao_da_pagina($current_page);
if ($perm_pagina !== null && !can($perm_pagina)) {
    negar_acesso();
}

// Conta com senha padrão/temporária: só libera o painel depois que a senha for trocada
if (!empty($_SESSION['trocar_senha']) && $current_page !== 'perfil.php') {
    header('Location: ' . BASE_URL . '/admin/perfil.php?trocar=1');
    exit;
}

// Páginas que pertencem a um item de menu diferente do próprio nome
$nav_alias = ['history.php' => 'noticias.php'];
$nav_active = $nav_alias[$current_page] ?? $current_page;

// Pendências reais (somente leitura) para notificações e selos do menu — respeitam o papel do usuário
$pend_pautas = 0;
$pend_coment = 0;
$rev_noticias = 0;
$pend_cadastros = 0;
$pautas_atrasadas = 0;
$minhas_pautas = 0;
$pdo_shell = getDBConnection();
if ($pdo_shell) {
    if (can('pautas.gerir')) {
        try {
            $pend_pautas = (int)$pdo_shell->query("SELECT COUNT(*) FROM pautas_sugestoes WHERE status = 'pendente'")->fetchColumn();
        } catch (Exception $e) {
            $pend_pautas = 0;
        }
        try {
            $pautas_atrasadas = (int)$pdo_shell->query("SELECT COUNT(*) FROM pautas_sugestoes p LEFT JOIN noticias n ON n.id = p.noticia_id WHERE p.prazo IS NOT NULL AND p.prazo < CURDATE() AND p.status = 'aprovada' AND (n.id IS NULL OR n.status NOT IN ('publicado','arquivado'))")->fetchColumn();
        } catch (Exception $e) {
            $pautas_atrasadas = 0;
        }
    } else {
        try {
            $stp = $pdo_shell->prepare("SELECT COUNT(*) FROM pautas_sugestoes p LEFT JOIN noticias n ON n.id = p.noticia_id WHERE p.responsavel_id = ? AND p.status = 'aprovada' AND (n.id IS NULL OR n.status NOT IN ('publicado','arquivado'))");
            $stp->execute([user_id()]);
            $minhas_pautas = (int)$stp->fetchColumn();
        } catch (Exception $e) {
            $minhas_pautas = 0;
        }
    }
    if (can('comentarios.moderar')) {
        try {
            $pend_coment = (int)$pdo_shell->query("SELECT COUNT(*) FROM comentarios WHERE status = 'pendente'")->fetchColumn();
        } catch (Exception $e) {
            $pend_coment = 0;
        }
    }
    if (can('noticias.ver_todas')) {
        try {
            $rev_noticias = (int)$pdo_shell->query("SELECT COUNT(*) FROM noticias WHERE status = 'revisao'")->fetchColumn();
        } catch (Exception $e) {
            $rev_noticias = 0;
        }
    }
    if (can('usuarios.gerir')) {
        try {
            $pend_cadastros = (int)$pdo_shell->query("SELECT COUNT(*) FROM usuarios WHERE cadastro_pendente = 1 AND ativo = 0")->fetchColumn();
        } catch (Exception $e) {
            $pend_cadastros = 0;
        }
        try {
            $pend_resets = (int)$pdo_shell->query("SELECT COUNT(*) FROM senha_resets WHERE canal = 'admin' AND token_hash IS NULL AND usado_em IS NULL")->fetchColumn();
        } catch (Exception $e) {
            $pend_resets = 0;
        }
    }
}
$pend_resets = $pend_resets ?? 0;
$nav_badges = ['pautas.php' => $pend_pautas + $pautas_atrasadas + $minhas_pautas, 'comentarios.php' => $pend_coment, 'noticias.php' => $rev_noticias, 'users.php' => $pend_cadastros + $pend_resets];

$notificacoes = [];
if ($pend_pautas > 0) {
    $notificacoes[] = ['pautas.php', 'inbox', $pend_pautas . ($pend_pautas === 1 ? ' nova sugestão de pauta' : ' novas sugestões de pauta'), 'Aguardando análise da redação'];
}
if ($pautas_atrasadas > 0) {
    $notificacoes[] = ['pautas.php?filtro=atrasadas', 'clock', $pautas_atrasadas . ($pautas_atrasadas === 1 ? ' pauta com prazo vencido' : ' pautas com prazo vencido'), 'Cobre o responsável ou renegocie o prazo'];
}
if ($minhas_pautas > 0) {
    $notificacoes[] = ['pautas.php', 'inbox', $minhas_pautas . ($minhas_pautas === 1 ? ' pauta atribuída a você' : ' pautas atribuídas a você'), 'Abra a pauta para escrever a matéria'];
}
if ($pend_coment > 0) {
    $notificacoes[] = ['comentarios.php', 'message', $pend_coment . ($pend_coment === 1 ? ' comentário pendente' : ' comentários pendentes'), 'Aguardando moderação'];
}
if ($rev_noticias > 0) {
    $notificacoes[] = ['noticias.php?status=revisao', 'news', $rev_noticias . ($rev_noticias === 1 ? ' notícia em revisão' : ' notícias em revisão'), 'Aguardando aprovação'];
}
if ($pend_cadastros > 0) {
    $notificacoes[] = ['users.php', 'user-plus', $pend_cadastros . ($pend_cadastros === 1 ? ' cadastro aguardando aprovação' : ' cadastros aguardando aprovação'), 'Libere ou recuse o acesso'];
}
if ($pend_resets > 0) {
    $notificacoes[] = ['users.php', 'key', $pend_resets . ($pend_resets === 1 ? ' pedido de redefinição de senha' : ' pedidos de redefinição de senha'), 'Gere o link único para o usuário'];
}
$notif_total = $pend_pautas + $pautas_atrasadas + $minhas_pautas + $pend_coment + $rev_noticias + $pend_cadastros + $pend_resets;

// Estrutura do menu (grupos > itens). Item cujo arquivo ainda não existe é exibido desativado.
$nav_groups = [
    'Gerenciamento' => [
        ['dashboard.php',   'Dashboard',            'dashboard', null],
        ['noticias.php',    'Notícias',             'news',      null],
        ['editor.php',      'Editor de notícias',   'pen',       null],
        ['categorias.php',  'Categorias',           'folder',    'categorias.gerir'],
        ['autores.php',     'Autores e equipe',     'users',     'autores.gerir'],
        ['media.php',       'Biblioteca de mídia',  'image',     null],
        ['fontes.php',      'Banco de fontes',      'contact',   null],
        ['homepage.php',    'Página Inicial',       'layout',    'homepage.gerir'],
    ],
    'Interação' => [
        ['enquetes.php',    'Enquetes',             'chart',     'enquetes.gerir'],
        ['pautas.php',      'Pautas',               'inbox',     null],
        ['comentarios.php', 'Comentários',          'message',   'comentarios.moderar'],
    ],
    'Portal' => [
        ['jogos.php',       'Jogos escolares',      'trophy',    'conteudo.gerir'],
        ['clube-livro.php', 'Clube do Livro',       'book',      'conteudo.gerir'],
        ['processos.php',   'Processos seletivos',  'calendar',  'conteudo.gerir'],
    ],
    'Publicação' => [
        ['edicoes.php',     'Edições',              'newspaper', 'edicoes.gerir'],
        ['agendamento.php', 'Agendamento',          'calendar',  'agendamento.gerir'],
        ['analytics.php',   'Audiência',            'trending',  'analytics.ver'],
    ],
    'Sistema' => [
        ['users.php',       'Equipe e permissões',  'shield',    'usuarios.gerir'],
        ['auditoria.php',   'Auditoria',            'history',   'auditoria.ver'],
        ['backup.php',      'Backup e saúde',       'database',  'backup.gerir'],
        ['settings.php',    'Configurações gerais', 'sliders',   'config.gerir'],
    ],
];

$crumb = isset($admin_breadcrumb) ? (string)$admin_breadcrumb : (string)($admin_title ?? 'Visão geral');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <script>document.documentElement.classList.add('js');</script>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="icon" href="<?= BASE_URL ?>/assets/favicon/admin-favicon.ico" sizes="48x48">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= BASE_URL ?>/assets/favicon/admin-favicon-32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="<?= BASE_URL ?>/assets/favicon/admin-favicon-16.png">
  <link rel="apple-touch-icon" href="<?= BASE_URL ?>/assets/favicon/admin-apple-touch-icon.png">
  <meta name="robots" content="noindex, nofollow">
  <title><?= isset($admin_title) ? e((string)$admin_title) . ' | ' : '' ?>O FAROL — Painel Administrativo</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Newsreader:ital,opsz,wght@0,6..72,500;0,6..72,600;0,6..72,700;1,6..72,500&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css?v=<?= @filemtime(__DIR__ . '/../assets/css/main.css') ?: 1 ?>">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/admin-fiel.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin-fiel.css') ?: 1 ?>">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/ai-assistant.css?v=<?= @filemtime(__DIR__ . '/../assets/css/ai-assistant.css') ?: 1 ?>">
  <meta name="csrf-token" content="<?= csrf_token() ?>">
  <script>window.FAROL_BASE_URL='<?= BASE_URL ?>';window.FAROL_CSRF='<?= csrf_token() ?>';</script>
</head>
<body class="admin">

  <a href="#conteudo" class="skip-link">Pular para o conteúdo</a>
  <div class="sidebar-scrim" data-menu-close></div>

  <!-- ===== SIDEBAR ===== -->
  <aside class="sidebar" id="sidebar" aria-label="Navegação principal">
    <a href="<?= BASE_URL ?>/admin/dashboard.php" class="sidebar__brand" aria-label="O Farol — ir para o dashboard">
      <span class="brand-mark">F</span>
      <span>
        <span class="brand-name" style="display:block">O FAROL</span>
        <span class="brand-sub" style="display:block">Jornal escolar</span>
      </span>
    </a>

    <nav class="sidebar__scroll">
      <?php foreach ($nav_groups as $group_title => $items): ?>
        <?php if (!array_filter($items, static fn($it) => $it[3] === null || can($it[3]))) { continue; } ?>
        <div class="nav-group">
          <div class="nav-group__title"><?= e($group_title) ?></div>
          <?php foreach ($items as [$file, $label, $icon, $perm_item]): ?>
            <?php if ($perm_item !== null && !can($perm_item)) { continue; } ?>
            <?php if (is_file(__DIR__ . '/' . $file)): ?>
              <a href="<?= BASE_URL ?>/admin/<?= e($file) ?>" class="nav-item <?= $nav_active === $file ? 'is-active' : '' ?>"<?= $nav_active === $file ? ' aria-current="page"' : '' ?>>
                <?= ui_icon($icon) ?>
                <span class="nav-item__label"><?= e($label) ?></span>
                <?php if (($nav_badges[$file] ?? 0) > 0): ?>
                  <span class="nav-count" title="<?= e($file === 'noticias.php' ? 'Em revisão' : ($file === 'users.php' ? 'Cadastros pendentes' : 'Pendentes')) ?>"><?= (int)$nav_badges[$file] ?></span>
                <?php endif; ?>
              </a>
            <?php else: ?>
              <span class="nav-item is-disabled" aria-disabled="true" title="Esta seção ainda não está disponível nesta instalação">
                <?= ui_icon($icon) ?>
                <span class="nav-item__label"><?= e($label) ?></span>
                <span class="nav-soon">Em breve</span>
              </span>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>

    <div class="sidebar__foot">
      <a href="<?= BASE_URL ?>/index.php" target="_blank" rel="noopener" class="btn btn--block">
        <?= ui_icon('eye', 'ic--sm') ?> Visualizar jornal <?= ui_icon('external', 'ic--sm') ?>
      </a>
    </div>
  </aside>

  <!-- ===== ÁREA PRINCIPAL ===== -->
  <div class="main">
    <header class="topbar">
      <button type="button" class="icon-btn topbar__menu" data-menu-open aria-label="Abrir menu" aria-controls="sidebar"><?= ui_icon('menu') ?></button>

      <nav class="crumbs" aria-label="Você está em">
        <span>Painel</span><?= ui_icon('chevron-r') ?><strong><?= e($crumb) ?></strong>
      </nav>

      <div class="topbar__spacer"></div>

      <button type="button" class="topbar__search" data-global-search-open aria-label="Abrir busca global">
        <?= ui_icon('search') ?>
        <span class="topbar__search-txt">Buscar no painel…</span>
        <span class="kbd" aria-hidden="true">/</span>
      </button>
      <button type="button" class="icon-btn topbar__search-btn" data-global-search-open aria-label="Buscar no painel">
        <?= ui_icon('search') ?>
      </button>

      <!-- Notificações (pendências reais da redação) -->
      <div class="dropdown" data-dropdown>
        <button type="button" class="icon-btn" data-dropdown-toggle aria-label="Notificações" aria-haspopup="true" aria-expanded="false">
          <?= ui_icon('bell') ?>
          <?php if ($notif_total > 0): ?><span class="dot-badge"><?= $notif_total > 99 ? '99+' : $notif_total ?></span><?php endif; ?>
        </button>
        <div class="dropdown__panel" style="min-width:320px">
          <div class="dropdown__head">Notificações</div>
          <?php if (empty($notificacoes)): ?>
            <div class="dropdown__empty"><?= ui_icon('check-c', 'ic--lg') ?><br>Tudo em dia. Nenhuma pendência no momento.</div>
          <?php else: ?>
            <?php foreach ($notificacoes as [$n_href, $n_icon, $n_title, $n_sub]): ?>
              <a href="<?= BASE_URL ?>/admin/<?= e($n_href) ?>" class="dropdown__item">
                <?= ui_icon($n_icon) ?>
                <span><?= e($n_title) ?><small><?= e($n_sub) ?></small></span>
              </a>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>

      <!-- Perfil -->
      <div class="dropdown" data-dropdown>
        <button type="button" class="profile-btn" data-dropdown-toggle aria-haspopup="true" aria-expanded="false">
          <span class="avatar"><?= e(ui_initials($user['nome'])) ?></span>
          <span class="profile-btn__txt">
            <span class="profile-btn__name" style="display:block"><?= e($user['nome']) ?></span>
            <span class="profile-btn__role" style="display:block"><?= e(ui_role_label($user['papel'])) ?></span>
          </span>
          <?= ui_icon('chevron-d', 'ic--sm') ?>
        </button>
        <div class="dropdown__panel">
          <div class="dropdown__head" style="text-transform:none;letter-spacing:0"><?= e($user['email']) ?></div>
          <a href="<?= BASE_URL ?>/admin/perfil.php" class="dropdown__item"><?= ui_icon('user') ?> Meu perfil</a>
          <a href="<?= BASE_URL ?>/index.php" target="_blank" rel="noopener" class="dropdown__item"><?= ui_icon('eye') ?> Visualizar jornal</a>
          <div class="dropdown__sep"></div>
          <a href="<?= BASE_URL ?>/admin/logout.php" class="dropdown__item dropdown__item--danger"><?= ui_icon('logout') ?> Sair</a>
        </div>
      </div>
    </header>

    <main class="content" id="conteudo">
