<?php
/**
 * O FAROL - Gestão de Equipe e Permissões de Usuários do Sistema
 */
declare(strict_types=1);
$admin_title = "Equipe e permissões";
$admin_breadcrumb = "Equipe e permissões";
require_once __DIR__ . '/header.php';

// Apenas Administradores e Editores-Chefe podem gerenciar usuários
require_login(['admin', 'editor_chefe']);

$pdo = getDBConnection();
$sucesso = '';
$erro = '';

// Processamento de Ações: salvar, alternar status, excluir, aprovar/recusar cadastros
$sou_admin = user_role() === 'admin';
$meu_id = user_id();

/** Carrega o usuário-alvo e aplica as regras de hierarquia. Retorna [usuario|null, mensagem_de_erro|null]. */
$carregar_alvo = function (PDO $pdo, int $id) use ($sou_admin): array {
    $st = $pdo->prepare("SELECT id, nome, papel, ativo, cadastro_pendente FROM usuarios WHERE id = ? LIMIT 1");
    $st->execute([$id]);
    $alvo = $st->fetch();
    if (!$alvo) {
        return [null, 'Usuário não encontrado.'];
    }
    if (!$sou_admin && $alvo['papel'] === 'admin') {
        return [null, 'Somente administradores podem alterar contas de administrador.'];
    }
    return [$alvo, null];
};

/** Garante que o sistema nunca fique sem administrador ativo. */
$restam_admins = function (PDO $pdo, int $ignorar_id): int {
    $st = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE papel = 'admin' AND ativo = 1 AND id <> ?");
    $st->execute([$ignorar_id]);
    return (int)$st->fetchColumn();
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = 'Sessão expirada. Tente novamente.';
    } elseif (!$pdo) {
        $erro = 'Banco de dados indisponível.';
    } else {
        $acao = $_POST['acao'] ?? '';

        try {
            if ($acao === 'salvar_usuario') {
                $id = (int)($_POST['id'] ?? 0);
                $nome = trim($_POST['nome'] ?? '');
                $email = mb_strtolower(trim($_POST['email'] ?? ''));
                $papel = (string)($_POST['papel'] ?? 'editor');
                $senha = $_POST['senha'] ?? '';
                $ativo = isset($_POST['ativo']) ? 1 : 0;

                if (!in_array($papel, FAROL_PAPEIS, true)) {
                    $papel = 'colaborador';
                }

                if (empty($nome) || empty($email)) {
                    $erro = 'Nome e e-mail são obrigatórios.';
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $erro = 'Formato de e-mail inválido.';
                } elseif ($papel === 'admin' && !$sou_admin) {
                    $erro = 'Somente administradores podem conceder o papel de administrador.';
                } elseif (($id === 0 || $senha !== '') && ($msg_senha = farol_senha_invalida($senha)) !== null) {
                    $erro = $msg_senha;
                } else {
                    $stmtDup = $pdo->prepare("SELECT id FROM usuarios WHERE email = ? AND id <> ?");
                    $stmtDup->execute([$email, $id]);
                    if ($stmtDup->fetch()) {
                        $erro = 'Este endereço de e-mail já está cadastrado no sistema.';
                    } elseif ($id > 0) {
                        [$alvo, $msg] = $carregar_alvo($pdo, $id);
                        if ($msg !== null) {
                            $erro = $msg;
                        } elseif ($alvo['papel'] === 'admin' && ($papel !== 'admin' || !$ativo) && $restam_admins($pdo, $id) < 1) {
                            $erro = 'Não é possível rebaixar ou desativar o último administrador ativo.';
                        } elseif ($id === $meu_id && (!$ativo || $papel !== $alvo['papel'])) {
                            $erro = 'Você não pode alterar o próprio papel ou desativar a si mesmo.';
                        } else {
                            if ($senha !== '') {
                                $hash = password_hash($senha, PASSWORD_DEFAULT);
                                // Senha definida por outra pessoa é temporária: o usuário precisa trocá-la no próximo login
                                $stmt = $pdo->prepare("UPDATE usuarios SET nome = ?, email = ?, papel = ?, ativo = ?, senha = ?, trocar_senha = ?, cadastro_pendente = IF(? = 1, 0, cadastro_pendente) WHERE id = ?");
                                $stmt->execute([$nome, $email, $papel, $ativo, $hash, $id === $meu_id ? 0 : 1, $ativo, $id]);
                            } else {
                                $stmt = $pdo->prepare("UPDATE usuarios SET nome = ?, email = ?, papel = ?, ativo = ?, cadastro_pendente = IF(? = 1, 0, cadastro_pendente) WHERE id = ?");
                                $stmt->execute([$nome, $email, $papel, $ativo, $ativo, $id]);
                            }
                            $mudou_papel = $alvo['papel'] !== $papel ? " (papel: {$alvo['papel']} → {$papel})" : '';
                            log_audit('editar_usuario', 'usuarios', $id, "Usuário {$nome} atualizado{$mudou_papel}");
                            $sucesso = "Usuário {$nome} atualizado com sucesso!";
                        }
                    } else {
                        $hash = password_hash($senha, PASSWORD_DEFAULT);
                        $stmt = $pdo->prepare("INSERT INTO usuarios (nome, email, senha, papel, ativo, trocar_senha) VALUES (?, ?, ?, ?, ?, 1)");
                        $stmt->execute([$nome, $email, $hash, $papel, $ativo]);
                        $novoId = (int)$pdo->lastInsertId();
                        log_audit('criar_usuario', 'usuarios', $novoId, "Novo usuário {$nome} criado com papel {$papel}");
                        $sucesso = "Novo usuário {$nome} cadastrado. Ele precisará trocar a senha no primeiro acesso.";
                    }
                }
            } elseif ($acao === 'toggle_status') {
                $id = (int)($_POST['id'] ?? 0);
                [$alvo, $msg] = $carregar_alvo($pdo, $id);
                if ($id === $meu_id) {
                    $erro = 'Você não pode desativar seu próprio usuário em uso.';
                } elseif ($msg !== null) {
                    $erro = $msg;
                } elseif ($alvo['papel'] === 'admin' && (int)$alvo['ativo'] === 1 && $restam_admins($pdo, $id) < 1) {
                    $erro = 'Não é possível desativar o último administrador ativo.';
                } else {
                    $pdo->prepare("UPDATE usuarios SET ativo = NOT ativo, cadastro_pendente = 0 WHERE id = ?")->execute([$id]);
                    log_audit('status_usuario', 'usuarios', $id, ((int)$alvo['ativo'] === 1 ? 'Desativou' : 'Ativou') . " o usuário {$alvo['nome']}");
                    $sucesso = 'Status do usuário atualizado!';
                }
            } elseif ($acao === 'excluir') {
                $id = (int)($_POST['id'] ?? 0);
                [$alvo, $msg] = $carregar_alvo($pdo, $id);
                if ($id === $meu_id) {
                    $erro = 'Você não pode excluir sua própria conta enquanto estiver logado.';
                } elseif ($msg !== null) {
                    $erro = $msg;
                } elseif ($alvo['papel'] === 'admin' && (int)$alvo['ativo'] === 1 && $restam_admins($pdo, $id) < 1) {
                    $erro = 'Não é possível excluir o último administrador ativo.';
                } else {
                    $pdo->prepare("DELETE FROM usuarios WHERE id = ?")->execute([$id]);
                    log_audit('excluir_usuario', 'usuarios', $id, "Usuário {$alvo['nome']} excluído do sistema");
                    $sucesso = 'Usuário excluído com sucesso!';
                }
            } elseif ($acao === 'aprovar_cadastro' || $acao === 'recusar_cadastro') {
                $id = (int)($_POST['id'] ?? 0);
                [$alvo, $msg] = $carregar_alvo($pdo, $id);
                if ($msg !== null) {
                    $erro = $msg;
                } elseif (empty($alvo['cadastro_pendente']) || (int)$alvo['ativo'] === 1) {
                    $erro = 'Este cadastro não está mais pendente.';
                } elseif ($acao === 'aprovar_cadastro') {
                    $papel = (string)($_POST['papel'] ?? 'colaborador');
                    if (!in_array($papel, FAROL_PAPEIS, true) || ($papel === 'admin' && !$sou_admin)) {
                        $papel = 'colaborador';
                    }
                    $pdo->prepare("UPDATE usuarios SET ativo = 1, cadastro_pendente = 0, papel = ? WHERE id = ?")->execute([$papel, $id]);
                    log_audit('aprovar_cadastro', 'usuarios', $id, "Cadastro de {$alvo['nome']} aprovado com papel {$papel}");
                    $sucesso = "Cadastro de {$alvo['nome']} aprovado. O acesso já está liberado.";
                } else {
                    $pdo->prepare("DELETE FROM usuarios WHERE id = ? AND cadastro_pendente = 1 AND ativo = 0")->execute([$id]);
                    log_audit('recusar_cadastro', 'usuarios', $id, "Cadastro de {$alvo['nome']} recusado");
                    $sucesso = "Cadastro de {$alvo['nome']} recusado e removido.";
                }
            }
        } catch (Exception $e) {
            $erro = farol_erro_seguro($e, 'Não foi possível concluir a operação com o usuário.');
        }
    }
}

// Lista usuários e cadastros pendentes
$usuarios = [];
$pendentes = [];
if ($pdo) {
    try {
        $stmt = $pdo->query("SELECT * FROM usuarios ORDER BY id ASC");
        foreach ($stmt->fetchAll() as $linha) {
            if (!empty($linha['cadastro_pendente']) && (int)$linha['ativo'] === 0) {
                $pendentes[] = $linha;
            } else {
                $usuarios[] = $linha;
            }
        }
    } catch (Exception $e) {
        $erro = $erro ?: farol_erro_seguro($e, 'Não foi possível carregar a equipe.');
    }
}

$link_reset_gerado = '';
$link_reset_nome = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gerar_link_reset'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = 'Sessão expirada. Recarregue a página e tente novamente.';
    } elseif ($pdo) {
        $resetId = (int)($_POST['reset_id'] ?? 0);
        try {
            $stR = $pdo->prepare("SELECT sr.id, sr.usuario_id, u.nome, u.ativo, u.cadastro_pendente FROM senha_resets sr INNER JOIN usuarios u ON u.id = sr.usuario_id WHERE sr.id = ? AND sr.canal = 'admin' AND sr.token_hash IS NULL AND sr.usado_em IS NULL LIMIT 1");
            $stR->execute([$resetId]);
            $req = $stR->fetch();
            if ($req && (int)$req['ativo'] === 1 && (int)$req['cadastro_pendente'] === 0) {
                $uidR = (int)$req['usuario_id'];
                $token = bin2hex(random_bytes(32));
                $hash  = hash('sha256', $token);
                $pdo->prepare("UPDATE senha_resets SET usado_em = NOW() WHERE usuario_id = ? AND usado_em IS NULL AND id <> ?")->execute([$uidR, $resetId]);
                $pdo->prepare("UPDATE senha_resets SET token_hash = ?, expira_em = DATE_ADD(NOW(), INTERVAL 30 MINUTE), atendido_por = ? WHERE id = ?")->execute([$hash, user_id(), $resetId]);
                $baseLink = farol_app_url() !== '' ? farol_app_url() : BASE_URL;
                $link_reset_gerado = $baseLink . '/admin/redefinir-senha.php?token=' . $token;
                $link_reset_nome = (string)$req['nome'];
                log_audit('reset_link_admin', 'usuarios', $uidR, 'Link de redefinição gerado pelo administrador');
            } else {
                $erro = 'Pedido inválido ou conta inativa.';
            }
        } catch (Throwable $e) {
            $erro = farol_erro_seguro($e, 'Erro ao gerar link de redefinição.');
        }
    }
}

$pedidos_reset = [];
if ($pdo) {
    try {
        $pedidos_reset = $pdo->query("
            SELECT sr.id, sr.usuario_id, sr.criado_em, u.nome, u.email
            FROM senha_resets sr
            INNER JOIN usuarios u ON u.id = sr.usuario_id
            WHERE sr.canal = 'admin' AND sr.token_hash IS NULL AND sr.usado_em IS NULL
            ORDER BY sr.criado_em DESC
        ")->fetchAll();
    } catch (Throwable $e) {}
}

// Papéis disponíveis com descrições amigáveis
$papeis = [
    'admin' => ['nome' => 'Administrador', 'desc' => 'Acesso total a todas as configurações e equipe', 'cor' => 'bg-red-50 text-red-700 border-red-200'],
    'editor_chefe' => ['nome' => 'Editor-chefe', 'desc' => 'Aprova, agenda e publica conteúdos da redação', 'cor' => 'bg-amber-50 text-amber-700 border-amber-200'],
    'editor' => ['nome' => 'Editor', 'desc' => 'Escreve, formata e edita matérias e mídias', 'cor' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
    'colaborador' => ['nome' => 'Colaborador', 'desc' => 'Envia sugestões e rascunhos para revisão', 'cor' => 'bg-sky-50 text-sky-700 border-sky-200']
];
?>

<?= ui_page_header('Equipe e permissões', 'Gerencie os acessos administrativos, credenciais e níveis editoriais do jornal.',
    '<button type="button" class="btn btn--primary" data-modal-open="modal-novo-usuario">' . ui_icon('user-plus') . ' Novo membro da equipe</button>') ?>

<?= ui_alerts(strip_tags((string)$sucesso), (string)$erro) ?>

<?php if ($link_reset_gerado !== ''): ?>
  <div class="card" style="margin-bottom:18px;border-left:3px solid var(--brand,#0e3a4b)">
    <div class="card__body">
      <div class="row row--between" style="margin-bottom:8px">
        <strong class="text-sm">Link de redefinição gerado para <?= e($link_reset_nome) ?></strong>
        <span class="badge badge--warn">Válido por 30 min · Uso único</span>
      </div>
      <p class="muted text-sm" style="margin:0 0 10px">Copie e entregue este link à pessoa. Por segurança, ele não será exibido novamente.</p>
      <div class="row" style="gap:8px">
        <input type="text" class="input" readonly value="<?= e($link_reset_gerado) ?>" onclick="this.select()" style="font-family:var(--mono,monospace);font-size:12px">
        <button type="button" class="btn btn--primary" data-copy="<?= e($link_reset_gerado) ?>">Copiar link</button>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if (!empty($pedidos_reset)): ?>
  <div class="card" style="margin-bottom:18px">
    <div class="card__head">
      <h2 class="card__title">Pedidos de redefinição de senha</h2>
      <span class="badge badge--warn"><?= count($pedidos_reset) ?></span>
    </div>
    <div class="card__body" style="display:grid;gap:10px">
      <?php foreach ($pedidos_reset as $pr): ?>
        <div class="row row--between" style="padding:10px 12px;border:1px solid var(--line);border-radius:8px;gap:12px">
          <div>
            <strong><?= e((string)$pr['nome']) ?></strong>
            <div class="muted text-sm"><?= e((string)$pr['email']) ?> · <?= e(date('d/m/Y H:i', strtotime((string)$pr['criado_em']))) ?></div>
          </div>
          <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="reset_id" value="<?= (int)$pr['id'] ?>">
            <button type="submit" name="gerar_link_reset" value="1" class="btn btn--sm btn--primary">Gerar link de redefinição</button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>

<?php $tons_papel = ['admin' => 'accent', 'editor_chefe' => 'warn', 'editor' => 'ok', 'colaborador' => 'info']; ?>

<?php if (!empty($pendentes)): ?>
<!-- Cadastros aguardando aprovação -->
<div class="card card--flush mb-6" id="cadastros-pendentes">
  <div class="card__head">
    <div>
      <div class="card__title">Cadastros aguardando aprovação</div>
      <div class="card__sub"><?= count($pendentes) ?> pessoa<?= count($pendentes) === 1 ? '' : 's' ?> solicitou acesso ao painel</div>
    </div>
  </div>
  <div class="tbl-wrap">
    <table class="tbl" style="min-width:720px">
      <thead><tr><th>Solicitante</th><th>E-mail</th><th>Pedido em</th><th class="t-right">Decisão</th></tr></thead>
      <tbody>
        <?php foreach ($pendentes as $pd): ?>
          <tr>
            <td><div class="cell"><span class="avatar"><?= e(ui_initials($pd['nome'])) ?></span><div class="cell__title"><?= e($pd['nome']) ?></div></div></td>
            <td class="mono"><?= e($pd['email']) ?></td>
            <td class="t-nowrap muted"><?= e(ui_date($pd['criado_em'] ?? null)) ?></td>
            <td class="t-right t-nowrap">
              <form action="<?= BASE_URL ?>/admin/users.php" method="POST" style="display:inline-flex;gap:6px;align-items:center">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="id" value="<?= (int)$pd['id'] ?>">
                <select name="papel" class="select" style="height:30px;padding-top:0;padding-bottom:0;font-size:12.25px" aria-label="Papel para <?= e($pd['nome']) ?>">
                  <option value="colaborador">Colaborador</option>
                  <option value="editor">Editor</option>
                  <?php if ($sou_admin): ?><option value="editor_chefe">Editor-chefe</option><?php endif; ?>
                </select>
                <button type="submit" name="acao" value="aprovar_cadastro" class="btn btn--sm btn--primary"><?= ui_icon('check', 'ic--sm') ?> Aprovar</button>
                <button type="submit" name="acao" value="recusar_cadastro" class="btn btn--sm btn--danger" onclick="return confirm('Recusar e remover este cadastro?');">Recusar</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<!-- Níveis de acesso -->
<div class="role-strip">
  <?php foreach ($papeis as $chave => $info):
    $tone_r = $tons_papel[$chave] ?? 'neutral';
  ?>
    <div class="role-cell role-cell--<?= e($tone_r) ?>">
      <?= ui_badge($info['nome'], $tone_r) ?>
      <p><?= e($info['desc']) ?></p>
    </div>
  <?php endforeach; ?>
</div>

<div class="card card--flush">
  <div class="card__head">
    <div>
      <div class="card__title">Membros com acesso ao CMS</div>
      <div class="card__sub"><?= count($usuarios) ?> cadastrado<?= count($usuarios) === 1 ? '' : 's' ?></div>
    </div>
  </div>

  <?php if (empty($usuarios)): ?>
    <?= ui_empty('users', 'Nenhum membro encontrado', 'Cadastre os membros da equipe que terão acesso ao painel.') ?>
  <?php else: ?>
    <div class="tbl-wrap">
      <table class="tbl" style="min-width:820px">
        <thead>
          <tr><th>Usuário</th><th>E-mail</th><th>Papel</th><th>Status</th><th>Último login</th><th class="t-right">Ações</th></tr>
        </thead>
        <tbody>
          <?php foreach ($usuarios as $u): ?>
            <?php $eu = ((int)$u['id'] === (int)($_SESSION['usuario_id'] ?? 0)); ?>
            <tr>
              <td>
                <div class="cell">
                  <span class="avatar"><?= e(ui_initials($u['nome'])) ?></span>
                  <div>
                    <div class="cell__title"><?= e($u['nome']) ?> <?php if ($eu): ?><?= ui_badge('Você', 'brand') ?><?php endif; ?></div>
                    <div class="cell__meta">Cadastrado em <?= e(ui_date($u['criado_em'] ?? null, false)) ?></div>
                  </div>
                </div>
              </td>
              <td class="mono"><?= e($u['email']) ?></td>
              <td><?= ui_badge($papeis[$u['papel']]['nome'] ?? ucfirst((string)$u['papel']), $tons_papel[$u['papel']] ?? 'neutral') ?></td>
              <td><?= $u['ativo'] ? ui_badge('Ativo', 'ok') : ui_badge('Inativo', 'bad') ?></td>
              <td class="t-nowrap muted"><?= $u['ultimo_login'] ? e(ui_date($u['ultimo_login'])) : 'Nunca acessou' ?></td>
              <td class="t-right t-nowrap">
                <span class="row-actions">
                  <?php if ($sou_admin || $u['papel'] !== 'admin'): ?>
                  <button type="button" class="btn btn--sm btn--ghost" data-edit-user="<?= e((string)json_encode(['id' => (int)$u['id'], 'nome' => $u['nome'], 'email' => $u['email'], 'papel' => $u['papel'], 'ativo' => (int)$u['ativo']], JSON_UNESCAPED_UNICODE)) ?>">Editar</button>
                  <?php if (!$eu): ?>
                    <form action="<?= BASE_URL ?>/admin/users.php" method="POST" style="display:inline">
                      <input type="hidden" name="acao" value="toggle_status">
                      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                      <button type="submit" class="btn btn--sm btn--ghost"><?= $u['ativo'] ? 'Desativar' : 'Ativar' ?></button>
                    </form>
                    <form action="<?= BASE_URL ?>/admin/users.php" method="POST" style="display:inline"
                          data-confirm="O usuário <?= e($u['nome']) ?> será excluído permanentemente." data-confirm-title="Excluir usuário?" data-confirm-ok="Excluir">
                      <input type="hidden" name="acao" value="excluir">
                      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                      <button type="submit" class="icon-btn icon-btn--sm icon-btn--danger" title="Excluir" aria-label="Excluir <?= e($u['nome']) ?>"><?= ui_icon('trash') ?></button>
                    </form>
                  <?php endif; ?>
                  <?php endif; ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Modal: cadastro / edição -->
<div id="modal-novo-usuario" class="modal" role="dialog" aria-modal="true" aria-labelledby="modal-titulo">
  <form action="<?= BASE_URL ?>/admin/users.php" method="POST" class="modal__panel">
    <input type="hidden" name="acao" value="salvar_usuario">
    <input type="hidden" name="id" id="modal-id" value="0">
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <div class="modal__head">
      <h3 class="modal__title" id="modal-titulo">Novo membro da equipe</h3>
      <button type="button" class="icon-btn icon-btn--sm" data-modal-close aria-label="Fechar"><?= ui_icon('x') ?></button>
    </div>
    <div class="modal__body">
      <div class="field">
        <label class="label" for="modal-nome">Nome completo *</label>
        <input type="text" name="nome" id="modal-nome" required placeholder="Ex: Marina Costa" class="input">
      </div>
      <div class="field">
        <label class="label" for="modal-email">E-mail institucional *</label>
        <input type="email" name="email" id="modal-email" required placeholder="nome@ofarol.sescsenac.edu.br" class="input">
      </div>
      <div class="form-grid">
        <div class="field">
          <label class="label" for="modal-papel">Papel / nível *</label>
          <select name="papel" id="modal-papel" class="select">
            <option value="editor">Editor</option>
            <option value="editor_chefe">Editor-chefe</option>
            <option value="colaborador">Colaborador</option>
            <?php if ($sou_admin): ?><option value="admin">Administrador</option><?php endif; ?>
          </select>
        </div>
        <div class="field">
          <span class="label">Status</span>
          <label class="check" style="min-height:40px"><input type="checkbox" name="ativo" id="modal-ativo" value="1" checked> Conta ativa</label>
        </div>
      </div>
      <div class="field">
        <label class="label" for="modal-senha" id="label-senha">Senha de acesso *</label>
        <input type="password" name="senha" id="modal-senha" placeholder="Mín. 8 caracteres, letras e números" autocomplete="new-password" class="input">
        <span class="hint" id="hint-senha" hidden>Deixe em branco para manter a senha atual.</span>
      </div>
    </div>
    <div class="modal__foot">
      <button type="button" class="btn" data-modal-close>Cancelar</button>
      <button type="submit" class="btn btn--primary">Salvar membro</button>
    </div>
  </form>
</div>

<script>
(function () {
  var modal = document.getElementById('modal-novo-usuario');
  var f = function (id) { return document.getElementById(id); };

  function modoNovo() {
    f('modal-titulo').textContent = 'Novo membro da equipe';
    f('modal-id').value = '0';
    f('modal-nome').value = ''; f('modal-email').value = ''; f('modal-senha').value = '';
    f('modal-papel').value = 'editor'; f('modal-ativo').checked = true;
    f('modal-senha').required = true;
    f('label-senha').textContent = 'Senha de acesso *';
    f('modal-senha').placeholder = 'Mín. 8 caracteres, letras e números';
    f('hint-senha').hidden = true;
  }
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-edit-user]');
    if (!b) { return; }
    var u = JSON.parse(b.getAttribute('data-edit-user'));
    f('modal-titulo').textContent = 'Editar membro: ' + u.nome;
    f('modal-id').value = u.id; f('modal-nome').value = u.nome; f('modal-email').value = u.email;
    f('modal-papel').value = u.papel; f('modal-ativo').checked = (u.ativo == 1);
    f('modal-senha').value = ''; f('modal-senha').required = false;
    f('label-senha').textContent = 'Nova senha (opcional)';
    f('modal-senha').placeholder = '••••••••';
    f('hint-senha').hidden = false;
    window.farolModal.open('modal-novo-usuario');
  });
  modal.addEventListener('modal:close', modoNovo);
})();
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
