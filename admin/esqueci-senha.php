<?php
/**
 * O FAROL - Solicitação de Redefinição de Senha
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/ui.php';

farol_cabecalhos_seguranca();
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Robots-Tag: noindex, nofollow');

if (is_logged_in()) {
    header('Location: ' . BASE_URL . '/admin/dashboard.php');
    exit;
}

farol_garantir_schema();

$erro = '';
$enviado = false;
$modo_email = farol_email_configurado();
$email_digitado = '';

$email_a_enviar = null;
$nome_a_enviar = '';
$link_a_enviar = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = 'Sessão expirada. Recarregue a página e tente novamente.';
    } else {
        $email_digitado = trim((string)($_POST['email'] ?? ''));
        if ($email_digitado === '' || !filter_var($email_digitado, FILTER_VALIDATE_EMAIL)) {
            $erro = 'Informe um e-mail válido.';
        } else {
            $enviado = true;
            $pdo = getDBConnection();
            $ip = client_ip();

            if ($pdo) {
                try {
                    // Limpeza de registros expirados há mais de 1 dia
                    $pdo->prepare("DELETE FROM senha_resets WHERE expira_em IS NOT NULL AND expira_em < DATE_SUB(NOW(), INTERVAL 1 DAY)")->execute();

                    $ip_bloqueado = farol_contar_eventos_ip('reset_pedido', 15) >= 5;
                    log_audit('reset_pedido', 'usuarios', null, 'Solicitação de redefinição de senha');

                    if (!$ip_bloqueado) {
                        $st = $pdo->prepare("SELECT id, nome, email, ativo, cadastro_pendente FROM usuarios WHERE email = ? LIMIT 1");
                        $st->execute([$email_digitado]);
                        $u = $st->fetch();

                        if ($u) {
                            $uid = (int)$u['id'];
                            if ((int)$u['ativo'] !== 1 || (int)$u['cadastro_pendente'] !== 0) {
                                log_audit('reset_ignorado_inativo', 'usuarios', $uid, 'Pedido para conta inativa ou pendente');
                            } else {
                                $stCnt = $pdo->prepare("SELECT COUNT(*) FROM senha_resets WHERE usuario_id = ? AND criado_em >= DATE_SUB(NOW(), INTERVAL 1 HOUR)");
                                $stCnt->execute([$uid]);
                                if ((int)$stCnt->fetchColumn() >= 3) {
                                    log_audit('reset_limite_conta', 'usuarios', $uid, 'Limite horário de pedidos atingido');
                                } else {
                                    // Invalida pedidos/tokens anteriores da mesma conta
                                    $pdo->prepare("UPDATE senha_resets SET usado_em = NOW() WHERE usuario_id = ? AND usado_em IS NULL")->execute([$uid]);

                                    if ($modo_email) {
                                        $token = bin2hex(random_bytes(32));
                                        $hash  = hash('sha256', $token);
                                        $stIns = $pdo->prepare("INSERT INTO senha_resets (usuario_id, token_hash, canal, expira_em, ip) VALUES (?, ?, 'email', DATE_ADD(NOW(), INTERVAL 30 MINUTE), ?)");
                                        $stIns->execute([$uid, $hash, $ip]);

                                        $email_a_enviar = (string)$u['email'];
                                        $nome_a_enviar  = (string)$u['nome'];
                                        $link_a_enviar  = farol_app_url() . '/admin/redefinir-senha.php?token=' . $token;
                                    } else {
                                        $stIns = $pdo->prepare("INSERT INTO senha_resets (usuario_id, token_hash, canal, expira_em, ip) VALUES (?, NULL, 'admin', NULL, ?)");
                                        $stIns->execute([$uid, $ip]);
                                    }
                                }
                            }
                        }
                    }
                } catch (Throwable $e) {
                    farol_erro_seguro($e, 'Falha ao processar pedido de redefinição.');
                }
            }
        }
    }
}

$css_main  = __DIR__ . '/../assets/css/main.css';
$css_admin = __DIR__ . '/../assets/css/admin-fiel.css';
$v_main    = is_file($css_main)  ? filemtime($css_main)  : time();
$v_admin   = is_file($css_admin) ? filemtime($css_admin) : time();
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
  <title>Esqueci minha senha | O FAROL</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Newsreader:ital,opsz,wght@0,6..72,500..700;1,6..72,500&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css?v=<?= $v_main ?>">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/admin-fiel.css?v=<?= $v_admin ?>">
</head>
<body class="admin auth">

  <div class="auth-shell">
    <aside class="auth-aside" aria-label="Identidade do jornal">
      <div class="brand">
        <span class="brand__mark" aria-hidden="true">F</span>
        <div>
          <div class="brand__name">O FAROL</div>
          <div class="brand__sub">Jornal Escolar</div>
        </div>
      </div>

      <div class="auth-aside__mid">
        <h2 class="auth-aside__quote">Recupere o acesso à redação.</h2>
        <p class="auth-aside__caption">
          Informe seu e-mail institucional para receber instruções seguras de redefinição de senha.
        </p>
      </div>

      <div class="auth-aside__foot">
        Redação escolar · Acesso protegido
      </div>
    </aside>

    <main class="auth-main">
      <div class="auth-card">
        <?php if ($enviado): ?>
          <div style="text-align:center;margin-bottom:16px">
            <div style="width:48px;height:48px;border-radius:50%;background:var(--info-bg,#eff6ff);color:var(--brand,#0e3a4b);display:inline-grid;place-items:center;margin-bottom:12px">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
            </div>
            <h1><?= $modo_email ? 'Verifique seu e-mail' : 'Solicitação registrada' ?></h1>
          </div>

          <div class="alert alert--ok" role="status" aria-live="polite" style="margin-bottom:20px">
            <?= ui_icon('check-c') ?>
            <div class="alert__text">
              <?php if ($modo_email): ?>
                Se houver uma conta com esse e-mail, enviamos um link para redefinir a senha. Confira também o spam. O link vale por 30 minutos.
              <?php else: ?>
                Se houver uma conta com esse e-mail, sua solicitação foi encaminhada ao administrador da redação para gerar um link de redefinição.
              <?php endif; ?>
            </div>
          </div>

          <a href="<?= BASE_URL ?>/admin/index.php" class="btn btn--primary btn--block" style="height:44px">Voltar ao login</a>
          <div class="auth-links" style="margin-top:14px;text-align:center">
            <a href="<?= BASE_URL ?>/admin/esqueci-senha.php" class="link text-sm">Não recebeu? Tentar de novo</a>
          </div>
        <?php else: ?>
          <h1>Esqueci minha senha</h1>
          <p class="auth-card__sub">Informe o e-mail cadastrado na sua conta.</p>

          <div aria-live="polite">
            <?= ui_alerts('', $erro) ?>
          </div>

          <form method="POST" action="" id="esqueci-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="field">
              <label class="label" for="email">E-mail</label>
              <input class="input" type="email" id="email" name="email" value="<?= e($email_digitado) ?>"
                     required autocomplete="email" autofocus placeholder="voce@escola.edu.br">
            </div>

            <button type="submit" class="btn btn--primary btn--block" id="esqueci-submit" style="height:44px;margin-top:6px">
              Enviar link de redefinição
            </button>
          </form>

          <div class="auth-links">
            <a href="<?= BASE_URL ?>/admin/index.php" class="link">← Voltar ao login</a>
          </div>
        <?php endif; ?>
      </div>
    </main>
  </div>

  <script>
    (function () {
      var f = document.getElementById('esqueci-form');
      if (f) {
        f.addEventListener('submit', function () {
          var b = document.getElementById('esqueci-submit');
          if (b) { b.classList.add('is-loading'); b.disabled = true; }
        });
      }
    })();
  </script>
</body>
</html>
<?php
if ($email_a_enviar !== null && $link_a_enviar !== '') {
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    $nomeSafe = htmlspecialchars($nome_a_enviar !== '' ? $nome_a_enviar : 'colaborador(a)', ENT_QUOTES, 'UTF-8');
    $linkSafe = htmlspecialchars($link_a_enviar, ENT_QUOTES, 'UTF-8');
    $html = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;color:#1e293b;line-height:1.6">'
          . '<h2 style="color:#0e3a4b;margin-bottom:8px">Redefinição de senha — O FAROL</h2>'
          . '<p>Olá, <strong>' . $nomeSafe . '</strong>.</p>'
          . '<p>Recebemos uma solicitação para redefinir a senha da sua conta no painel do jornal escolar <strong>O FAROL</strong>.</p>'
          . '<p style="margin:24px 0"><a href="' . $linkSafe . '" style="display:inline-block;background:#0e3a4b;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold">Redefinir minha senha</a></p>'
          . '<p style="font-size:13px;color:#475569">Ou copie e cole este link no navegador:<br><a href="' . $linkSafe . '" style="color:#0e3a4b;word-break:break-all">' . $linkSafe . '</a></p>'
          . '<p style="font-size:13px;color:#475569">Este link é válido por <strong>30 minutos</strong> e pode ser usado apenas uma vez.</p>'
          . '<hr style="border:0;border-top:1px solid #e2e8f0;margin:20px 0">'
          . '<p style="font-size:12px;color:#64748b">Se você não pediu esta alteração, ignore esta mensagem; sua senha não será alterada.</p>'
          . '<p style="font-size:12px;color:#64748b">O FAROL — Jornal Escolar</p>'
          . '</div>';
    $texto = "Olá, {$nome_a_enviar}.\n\n"
           . "Recebemos uma solicitação para redefinir sua senha no O FAROL.\n"
           . "Acesse o link abaixo (válido por 30 minutos, uso único):\n{$link_a_enviar}\n\n"
           . "Se você não pediu esta alteração, ignore esta mensagem; sua senha não será alterada.\n"
           . "O FAROL — Jornal Escolar";
    farol_enviar_email($email_a_enviar, 'Redefinição de senha — O FAROL', $html, $texto);
}
