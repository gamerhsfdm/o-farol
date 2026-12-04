<?php
/**
 * O FAROL - Edição de Perfil do Usuário Logado
 */
declare(strict_types=1);
$admin_title = "Meu perfil";
$admin_breadcrumb = "Meu perfil";
require_once __DIR__ . '/header.php';

$pdo = getDBConnection();
$userId = (int)($_SESSION['usuario_id'] ?? 0);
$sucesso = '';
$erro = '';

// Carrega dados atuais do usuário
$currentUser = null;
if ($pdo && $userId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ?");
    $stmt->execute([$userId]);
    $currentUser = $stmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = 'Sessão expirada. Tente novamente.';
    } else {
        $nome = trim($_POST['nome'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $senha_atual = $_POST['senha_atual'] ?? '';
        $nova_senha = $_POST['nova_senha'] ?? '';
        $confirma_senha = $_POST['confirma_senha'] ?? '';

        if (empty($nome) || empty($email)) {
            $erro = 'Nome e e-mail são obrigatórios.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erro = 'Formato de e-mail inválido.';
        } else {
            try {
                $precisa_trocar = !empty($_SESSION['trocar_senha']);
                $email = mb_strtolower($email);

                if ($precisa_trocar && empty($nova_senha)) {
                    throw new FarolValidacao('Defina uma nova senha para continuar usando o painel.');
                }

                $stmtDup = $pdo->prepare("SELECT id FROM usuarios WHERE email = ? AND id <> ?");
                $stmtDup->execute([$email, $userId]);
                if ($stmtDup->fetch()) {
                    throw new FarolValidacao('Este e-mail já está em uso por outra conta.');
                }

                // Se o usuário deseja alterar a senha
                if (!empty($nova_senha)) {
                    if (empty($senha_atual)) {
                        throw new FarolValidacao('Para cadastrar uma nova senha, informe a sua senha atual.');
                    }
                    if (!password_verify($senha_atual, $currentUser['senha'])) {
                        throw new FarolValidacao('A senha atual informada está incorreta.');
                    }
                    if (($msg_senha = farol_senha_invalida($nova_senha)) !== null) {
                        throw new FarolValidacao($msg_senha);
                    }
                    if ($nova_senha === $senha_atual) {
                        throw new FarolValidacao('A nova senha precisa ser diferente da senha atual.');
                    }
                    if ($nova_senha !== $confirma_senha) {
                        throw new FarolValidacao('A confirmação da nova senha não confere.');
                    }

                    $novoHash = password_hash($nova_senha, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE usuarios SET nome = ?, email = ?, senha = ?, trocar_senha = 0, senha_alterada_em = NOW() WHERE id = ?");
                    $stmt->execute([$nome, $email, $novoHash, $userId]);
                    $_SESSION['trocar_senha'] = 0;
                    session_regenerate_id(true);
                    log_audit('alterar_senha', 'usuarios', $userId, 'Usuário alterou a própria senha');
                } else {
                    $stmt = $pdo->prepare("UPDATE usuarios SET nome = ?, email = ? WHERE id = ?");
                    $stmt->execute([$nome, $email, $userId]);
                }

                // Atualiza sessão
                $_SESSION['usuario_nome'] = $nome;
                $_SESSION['usuario_email'] = $email;
                $currentUser['nome'] = $nome;
                $currentUser['email'] = $email;

                log_audit('editar_perfil', 'usuarios', $userId, "Usuário {$nome} alterou seu próprio perfil");
                $sucesso = 'Perfil atualizado com sucesso!';
            } catch (FarolValidacao $e) {
                $erro = $e->getMessage();
            } catch (Exception $e) {
                $erro = farol_erro_seguro($e, 'Não foi possível salvar o perfil agora. Tente novamente.');
            }
        }
    }
}
?>

<?= ui_page_header('Meu perfil', 'Gerencie suas informações de acesso e credenciais de segurança.') ?>

<?= ui_alerts(strip_tags((string)$sucesso), (string)$erro, !empty($_SESSION['trocar_senha']) ? 'Por segurança, defina uma nova senha antes de continuar. O restante do painel fica bloqueado até lá.' : '') ?>

<div class="card mb-6" style="padding:18px 20px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px">
  <div class="row">
    <span class="avatar avatar--lg" style="width:52px;height:52px;font-size:18px"><?= e(ui_initials($currentUser['nome'] ?? '')) ?></span>
    <div>
      <div class="row" style="gap:8px">
        <h2 style="font-size:16px;font-weight:700"><?= e($currentUser['nome'] ?? 'Usuário') ?></h2>
        <?= ui_badge(ui_role_label($currentUser['papel'] ?? 'editor'), 'brand') ?>
      </div>
      <p class="muted text-sm" style="margin-top:2px"><?= e($currentUser['email'] ?? '') ?></p>
    </div>
  </div>
  <div class="row" style="gap:24px">
    <div>
      <div class="text-xs muted">Conta criada em</div>
      <div class="strong text-sm"><?= e(ui_date($currentUser['criado_em'] ?? null, false)) ?></div>
    </div>
    <div>
      <div class="text-xs muted">Último acesso</div>
      <div class="strong text-sm"><?= !empty($currentUser['ultimo_login']) ? e(ui_date($currentUser['ultimo_login'])) : 'Sessão atual' ?></div>
    </div>
  </div>
</div>

<form action="<?= BASE_URL ?>/admin/perfil.php" method="POST">
  <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

  <section class="settings-section">
    <div class="settings-section__aside">
      <h2>Dados de identificação</h2>
      <p>Como você aparece na equipe do jornal e seu e-mail de acesso.</p>
    </div>
    <div class="card">
      <div class="card__body">
        <div class="form-grid">
          <div class="field">
            <label class="label" for="pf-nome">Seu nome *</label>
            <input type="text" id="pf-nome" name="nome" required value="<?= e($currentUser['nome'] ?? '') ?>" class="input">
          </div>
          <div class="field">
            <label class="label" for="pf-email">Seu e-mail *</label>
            <input type="email" id="pf-email" name="email" required value="<?= e($currentUser['email'] ?? '') ?>" class="input">
          </div>
        </div>
      </div>
    </div>
  </section>

  <section class="settings-section">
    <div class="settings-section__aside">
      <h2>Alteração de senha</h2>
      <p>Preencha os campos apenas se desejar trocar a sua senha atual.</p>
    </div>
    <div class="card">
      <div class="card__body stack stack--sm">
        <div class="field">
          <label class="label" for="pf-atual">Senha atual</label>
          <input type="password" id="pf-atual" name="senha_atual" placeholder="••••••••" autocomplete="current-password" class="input">
        </div>
        <div class="form-grid">
          <div class="field">
            <label class="label" for="pf-nova">Nova senha</label>
            <input type="password" id="pf-nova" name="nova_senha" placeholder="Mín. 8 caracteres, letras e números" autocomplete="new-password" class="input">
          </div>
          <div class="field">
            <label class="label" for="pf-conf">Confirmar nova senha</label>
            <input type="password" id="pf-conf" name="confirma_senha" placeholder="Repita a nova senha" autocomplete="new-password" class="input">
          </div>
        </div>
      </div>
    </div>
  </section>

  <div class="settings-actions">
    <button type="submit" class="btn btn--primary"><?= ui_icon('save') ?> Salvar alterações do perfil</button>
  </div>
</form>

<?php require_once __DIR__ . '/footer.php'; ?>
