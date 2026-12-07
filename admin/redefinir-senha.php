<?php
/**
 * O FAROL - Redefinição de Senha por Token
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/ui.php';

farol_cabecalhos_seguranca();
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');

if (is_logged_in()) {
    header('Location: ' . BASE_URL . '/admin/dashboard.php');
    exit;
}

farol_garantir_schema();
$pdo = getDBConnection();

// Se veio token na URL, valida formato, guarda na sessão e redireciona sem o token na URL
if (isset($_GET['token'])) {
    $tUrl = trim((string)$_GET['token']);
    if ($tUrl !== '' && preg_match('/^[a-f0-9]{64}$/i', $tUrl)) {
        $_SESSION['_reset_token'] = strtolower($tUrl);
    } else {
        unset($_SESSION['_reset_token']);
    }
    header('Location: ' . BASE_URL . '/admin/redefinir-senha.php');
    exit;
}

$token = (string)($_SESSION['_reset_token'] ?? '');
$registro = null;
$erro = '';

if ($pdo && $token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
    $hash = hash('sha256', $token);
    $st = $pdo->prepare("
        SELECT sr.id AS reset_id, sr.usuario_id, sr.token_hash, u.nome, u.email, u.ativo, u.cadastro_pendente
        FROM senha_resets sr
        INNER JOIN usuarios u ON u.id = sr.usuario_id
        WHERE sr.token_hash = ? AND sr.usado_em IS NULL AND sr.expira_em > NOW()
        LIMIT 1
    ");
    $st->execute([$hash]);
    $cand = $st->fetch();
    if ($cand && hash_equals((string)$cand['token_hash'], $hash) && (int)$cand['ativo'] === 1 && (int)$cand['cadastro_pendente'] === 0) {
        $registro = $cand;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $registro) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $erro = 'Sessão expirada. Recarregue a página e tente novamente.';
    } else {
        $nova = (string)($_POST['nova_senha'] ?? '');
        $conf = (string)($_POST['confirmacao'] ?? '');

        $msgInvalida = farol_senha_invalida($nova);
        if ($msgInvalida !== null) {
            $erro = $msgInvalida;
        } elseif ($nova !== $conf) {
            $erro = 'A confirmação de senha não confere.';
        } else {
            try {
                $uid = (int)$registro['usuario_id'];
                $resetId = (int)$registro['reset_id'];
                $novaHash = password_hash($nova, PASSWORD_DEFAULT);

                $pdo->beginTransaction();
                $pdo->prepare("
                    UPDATE usuarios
                    SET senha = ?, trocar_senha = 0, tentativas_falhas = 0, bloqueado_ate = NULL, senha_alterada_em = NOW(), atualizado_em = NOW()
                    WHERE id = ?
                ")->execute([$novaHash, $uid]);

                $pdo->prepare("UPDATE senha_resets SET usado_em = NOW() WHERE usuario_id = ? AND usado_em IS NULL")->execute([$uid]);
                $pdo->commit();

                unset($_SESSION['_reset_token']);
                log_audit('senha_redefinida', 'usuarios', $uid, 'Senha redefinida via link (reset #' . $resetId . ')');

                if (farol_email_configurado()) {
                    $ip = client_ip();
                    $dataHora = date('d/m/Y H:i:s');
                    $nomeSafe = htmlspecialchars((string)$registro['nome'], ENT_QUOTES, 'UTF-8');
                    $html = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;color:#1e293b;line-height:1.6">'
                          . '<h2 style="color:#0e3a4b;margin-bottom:8px">Sua senha foi alterada — O FAROL</h2>'
                          . '<p>Olá, <strong>' . $nomeSafe . '</strong>.</p>'
                          . '<p>Confirmamos que a senha da sua conta no painel do <strong>O FAROL</strong> foi alterada em <strong>' . $dataHora . '</strong> (IP: ' . htmlspecialchars($ip, ENT_QUOTES, 'UTF-8') . ').</p>'
                          . '<p style="font-size:13px;color:#64748b">Se você não reconhece esta alteração, entre em contato imediatamente com a administração do jornal.</p>'
                          . '</div>';
                    farol_enviar_email((string)$registro['email'], 'Sua senha foi alterada — O FAROL', $html);
                }

                header('Location: ' . BASE_URL . '/admin/index.php?msg=senha_redefinida');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $erro = farol_erro_seguro($e, 'Não foi possível salvar a nova senha. Tente novamente.');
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
  <title>Redefinir senha | O FAROL</title>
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
          Escolha uma senha forte e exclusiva para proteger suas reportagens e publicações.
        </p>
      </div>

      <div class="auth-aside__foot">
        Redação escolar · Acesso protegido
      </div>
    </aside>

    <main class="auth-main">
      <div class="auth-card">
        <?php if (!$registro): ?>
          <h1>Link inválido ou expirado</h1>
          <p class="auth-card__sub">Este link de redefinição não é mais válido ou já foi utilizado.</p>
          <a href="<?= BASE_URL ?>/admin/esqueci-senha.php" class="btn btn--primary btn--block" style="height:44px;margin-top:12px">
            Solicitar novo link
          </a>
          <div class="auth-links">
            <a href="<?= BASE_URL ?>/admin/index.php" class="link">← Voltar ao login</a>
          </div>
        <?php else: ?>
          <h1>Definir nova senha</h1>
          <p class="auth-card__sub">Crie uma nova senha para sua conta.</p>

          <div aria-live="polite">
            <?= ui_alerts('', $erro) ?>
          </div>

          <form method="POST" action="" id="redefinir-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="field">
              <label class="label" for="nova_senha">Nova senha</label>
              <div class="input-group">
                <input class="input" type="password" id="nova_senha" name="nova_senha" required
                       autocomplete="new-password" autofocus placeholder="Mínimo 8 caracteres">
                <button type="button" class="input-group__btn" data-toggle-pass="nova_senha" aria-label="Mostrar senha">Mostrar</button>
              </div>
            </div>

            <div class="field">
              <label class="label" for="confirmacao">Confirmar nova senha</label>
              <div class="input-group">
                <input class="input" type="password" id="confirmacao" name="confirmacao" required
                       autocomplete="new-password" placeholder="Repita a nova senha">
                <button type="button" class="input-group__btn" data-toggle-pass="confirmacao" aria-label="Mostrar confirmação">Mostrar</button>
              </div>
            </div>

            <ul id="pw-checks" style="list-style:none;margin:0 0 14px;padding:10px 12px;border-radius:8px;background:var(--surface-2,#f8fafc);border:1px solid var(--line,#e2e8f0);font-size:12.5px;display:grid;gap:4px;color:var(--muted,#64748b)">
              <li data-req="len">• Mínimo de 8 caracteres</li>
              <li data-req="let">• Pelo menos uma letra</li>
              <li data-req="num">• Pelo menos um número</li>
              <li data-req="eq">• Confirmação igual à senha</li>
            </ul>

            <button type="submit" class="btn btn--primary btn--block" id="redefinir-submit" style="height:44px">
              Salvar nova senha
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
      document.querySelectorAll('[data-toggle-pass]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var inp = document.getElementById(btn.getAttribute('data-toggle-pass'));
          if (!inp) return;
          var isPwd = inp.type === 'password';
          inp.type = isPwd ? 'text' : 'password';
          btn.textContent = isPwd ? 'Ocultar' : 'Mostrar';
        });
      });

      var p1 = document.getElementById('nova_senha');
      var p2 = document.getElementById('confirmacao');
      var box = document.getElementById('pw-checks');
      function updateChecks() {
        if (!p1 || !p2 || !box) return;
        var v1 = p1.value, v2 = p2.value;
        var state = {
          len: v1.length >= 8,
          let: /[A-Za-z]/.test(v1),
          num: /[0-9]/.test(v1),
          eq:  v1.length > 0 && v1 === v2
        };
        Object.keys(state).forEach(function (k) {
          var li = box.querySelector('[data-req="' + k + '"]');
          if (!li) return;
          li.style.color = state[k] ? 'var(--ok, #15803d)' : 'var(--muted, #64748b)';
          li.style.fontWeight = state[k] ? '600' : '400';
        });
      }
      if (p1 && p2) {
        p1.addEventListener('input', updateChecks);
        p2.addEventListener('input', updateChecks);
      }

      var f = document.getElementById('redefinir-form');
      if (f) {
        f.addEventListener('submit', function () {
          var b = document.getElementById('redefinir-submit');
          if (b) { b.classList.add('is-loading'); b.disabled = true; }
        });
      }
    })();
  </script>
</body>
</html>
