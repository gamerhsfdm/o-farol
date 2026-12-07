<?php
/**
 * O FAROL - Login no Painel Administrativo CMS
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/ui.php';

farol_garantir_schema();

// Se já estiver logado, redireciona ao dashboard
if (is_logged_in()) {
    header("Location: " . BASE_URL . "/admin/dashboard.php");
    exit;
}

const LOGIN_MAX_FALHAS = 5;        // falhas seguidas antes de bloquear a conta
const LOGIN_BLOQUEIO_MIN = 15;     // duração do bloqueio, em minutos
const LOGIN_MAX_FALHAS_IP = 20;    // falhas por IP em 15 minutos

$erro = '';
$aviso = '';
$pdo = getDBConnection();
$registro_aberto = farol_config('registro_modo', 'aprovacao') !== 'fechado';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $aviso = match ($_GET['motivo'] ?? '') {
        'expirado'   => 'Sua sessão expirou por inatividade. Entre novamente.',
        'desativado' => 'Sua conta foi desativada ou removida. Fale com a coordenação da redação.',
        'senha'      => 'Sua senha foi alterada. Entre novamente com a nova senha.',
        'saiu'       => 'Você saiu do painel com segurança.',
        default      => ($_GET['msg'] ?? '') === 'senha_redefinida' ? 'Senha alterada. Entre com a nova senha.' : '',
    };
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';
    $csrf = $_POST['csrf_token'] ?? '';

    if (!verify_csrf($csrf)) {
        $erro = 'Sessão expirada. Tente novamente.';
    } elseif (empty($email) || empty($senha)) {
        $erro = 'Informe o e-mail e a senha de acesso.';
    } elseif (!$pdo) {
        $erro = 'Banco de dados inacessível no momento.';
    } elseif (farol_contar_eventos_ip('login_falha', 15) >= LOGIN_MAX_FALHAS_IP) {
        $erro = 'Muitas tentativas de acesso a partir desta rede. Aguarde alguns minutos e tente novamente.';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            // Sempre verifica um hash (mesmo sem usuário) para não revelar quais e-mails existem pelo tempo de resposta
            $hash_teste = '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ01234';
            $senha_confere = password_verify($senha, $user ? (string)$user['senha'] : $hash_teste);

            $bloqueado = $user && !empty($user['bloqueado_ate']) && strtotime((string)$user['bloqueado_ate']) > time();

            if ($bloqueado) {
                $falta = max(1, (int)ceil((strtotime((string)$user['bloqueado_ate']) - time()) / 60));
                $erro = "Acesso temporariamente bloqueado por excesso de tentativas. Tente novamente em {$falta} min.";
            } elseif ($user && $senha_confere && (int)$user['ativo'] === 1) {
                // Login com sucesso: renova o ID da sessão para evitar fixação de sessão
                session_regenerate_id(true);
                $_SESSION['usuario_id'] = (int)$user['id'];
                $_SESSION['usuario_nome'] = $user['nome'];
                $_SESSION['usuario_email'] = $user['email'];
                $_SESSION['usuario_papel'] = $user['papel'];
                $_SESSION['trocar_senha'] = !empty($user['trocar_senha']) ? 1 : 0;
                $_SESSION['usuario_senha_alterada_em'] = (string)($user['senha_alterada_em'] ?? '');
                $_SESSION['_ultima_atividade'] = time();
                $_SESSION['_revalidado_em'] = time();
                unset($_SESSION['csrf_token']);

                $stmtUp = $pdo->prepare("UPDATE usuarios SET ultimo_login = NOW(), tentativas_falhas = 0, bloqueado_ate = NULL WHERE id = ?");
                $stmtUp->execute([$user['id']]);

                log_audit('login', 'usuarios', (int)$user['id'], 'Login efetuado com sucesso');

                header("Location: " . BASE_URL . ($_SESSION['trocar_senha'] ? "/admin/perfil.php?trocar=1" : "/admin/dashboard.php"));
                exit;
            } elseif ($user && $senha_confere && (int)$user['ativo'] !== 1) {
                $erro = !empty($user['cadastro_pendente'])
                    ? 'Seu cadastro foi recebido e aguarda aprovação da coordenação da redação.'
                    : 'Esta conta está desativada. Fale com a coordenação da redação.';
            } else {
                // Falha: contabiliza e bloqueia a conta após várias tentativas seguidas
                if ($user) {
                    $falhas = (int)$user['tentativas_falhas'] + 1;
                    if ($falhas >= LOGIN_MAX_FALHAS) {
                        $pdo->prepare("UPDATE usuarios SET tentativas_falhas = 0, bloqueado_ate = DATE_ADD(NOW(), INTERVAL " . LOGIN_BLOQUEIO_MIN . " MINUTE) WHERE id = ?")->execute([$user['id']]);
                        log_audit('login_bloqueio', 'usuarios', (int)$user['id'], 'Conta bloqueada por ' . LOGIN_MAX_FALHAS . ' tentativas inválidas');
                    } else {
                        $pdo->prepare("UPDATE usuarios SET tentativas_falhas = ? WHERE id = ?")->execute([$falhas, $user['id']]);
                    }
                }
                log_audit('login_falha', 'usuarios', $user ? (int)$user['id'] : null, 'Tentativa de login inválida para ' . mb_substr($email, 0, 80));
                $erro = 'Credenciais de acesso incorretas ou conta inativa.';
            }
        } catch (Exception $e) {
            $erro = farol_erro_seguro($e, 'Não foi possível processar o login agora. Tente novamente.');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="icon" href="<?= BASE_URL ?>/assets/favicon/admin-favicon.ico" sizes="48x48">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= BASE_URL ?>/assets/favicon/admin-favicon-32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="<?= BASE_URL ?>/assets/favicon/admin-favicon-16.png">
  <link rel="apple-touch-icon" href="<?= BASE_URL ?>/assets/favicon/admin-apple-touch-icon.png">
  <meta name="robots" content="noindex, nofollow">
  <title>Login Administrativo — O FAROL</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Newsreader:ital,opsz,wght@0,6..72,500;0,6..72,600;0,6..72,700;1,6..72,500&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css?v=<?= @filemtime(__DIR__ . '/../assets/css/main.css') ?: 1 ?>">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/admin-fiel.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin-fiel.css') ?: 1 ?>">
</head>
<body class="admin auth">
  <div class="auth-shell">
    <aside class="auth-aside">
      <div class="row">
        <span class="brand-mark">F</span>
        <div><div class="brand-name">O FAROL</div><div class="brand-sub">Jornal escolar</div></div>
      </div>
      <div class="auth-aside__quote">
        <h2>A redação do Farol em um só lugar.</h2>
        <p>Escreva, revise e publique as reportagens da comunidade escolar com organização e segurança.</p>
      </div>
      <div class="auth-aside__foot">Jornal Escolar Sesc-Senac · Gestão editorial</div>
    </aside>
    <main class="auth-main">
      <div class="auth-card">
        <div class="auth-brand-mobile">
          <span class="brand-mark">F</span>
          <div><div class="brand-name">O FAROL</div><div class="brand-sub">Jornal escolar</div></div>
        </div>
        <h1>Entrar no painel</h1>
        <p class="auth-card__sub">Acesso restrito à equipe editorial. Use seu e-mail institucional.</p>

        <?= ui_alerts('', (string)$erro, (string)$aviso) ?>

        <form action="<?= BASE_URL ?>/admin/index.php" method="POST" class="stack stack--sm">
          <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
          <div class="field">
            <label class="label" for="login-email">E-mail administrativo</label>
            <input type="email" id="login-email" name="email" required autofocus autocomplete="username" placeholder="nome@ofarol.sescsenac.edu.br" class="input">
          </div>
          <div class="field">
            <div class="row row--between">
              <label class="label" for="login-senha">Senha</label>
              <span style="display:inline-flex;gap:10px;align-items:center">
                <a href="<?= BASE_URL ?>/admin/esqueci-senha.php" class="link text-sm">Esqueci minha senha</a>
                <?php if ($registro_aberto): ?><a href="<?= BASE_URL ?>/admin/registro.php" class="link text-sm">Solicitar acesso</a><?php endif; ?>
              </span>
            </div>
            <input type="password" id="login-senha" name="senha" required autocomplete="current-password" placeholder="••••••••" class="input">
          </div>
          <button type="submit" class="btn btn--primary btn--block" style="height:44px">Entrar no painel</button>
        </form>

        <div class="auth-links">
          <a href="<?= BASE_URL ?>/index.php" class="muted">← Voltar ao portal público</a>
        </div>
      </div>
    </main>
  </div>
<script>
document.addEventListener('submit', function (e) {
  var b = e.target.querySelector('button[type=submit]');
  if (b && !e.defaultPrevented) { setTimeout(function () { b.classList.add('is-loading'); }, 0); }
});
window.addEventListener('pageshow', function () { Array.prototype.forEach.call(document.querySelectorAll('.is-loading'), function (b) { b.classList.remove('is-loading'); }); });
</script>
</body>
</html>
