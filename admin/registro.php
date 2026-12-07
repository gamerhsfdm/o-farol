<?php
/**
 * O FAROL - Registro de Novo Membro / Criar Conta
 * Cadastro para novos repórteres e estudantes da redação com papel inicial 'colaborador'
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/ui.php';

farol_garantir_schema();

// Modos de cadastro (Configurações gerais): aprovacao | convite | fechado
$modo = farol_config('registro_modo', 'aprovacao');
if (!in_array($modo, ['aprovacao', 'convite', 'fechado'], true)) {
    $modo = 'aprovacao';
}
$codigo_convite = trim(farol_config('codigo_convite', ''));
if ($modo === 'convite' && $codigo_convite === '') {
    $modo = 'fechado'; // convite sem código definido = ninguém consegue se cadastrar
}

$erro = '';
$sucesso = '';
$pdo = getDBConnection();

if ($modo === 'fechado') {
    $erro = 'O cadastro de novos membros está fechado no momento. Fale com a coordenação da redação para receber acesso.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';

    if (!verify_csrf($csrf)) {
        $erro = 'Sessão expirada. Tente novamente.';
    } elseif (!empty($_POST['website'] ?? '')) {
        // Campo isca (honeypot): robôs preenchem, pessoas não veem.
        $sucesso = 'Cadastro recebido.';
    } elseif (farol_contar_eventos_ip('registro_conta', 60) >= 5) {
        $erro = 'Muitos cadastros a partir desta rede. Tente novamente mais tarde.';
    } else {
        $nome = trim($_POST['nome'] ?? '');
        $email = mb_strtolower(trim($_POST['email'] ?? ''));
        $senha = $_POST['senha'] ?? '';
        $senha_confirma = $_POST['senha_confirma'] ?? '';
        $codigo_digitado = trim($_POST['codigo_convite'] ?? '');

        if (empty($nome) || empty($email) || empty($senha)) {
            $erro = 'Por favor, preencha todos os campos obrigatórios.';
        } elseif (mb_strlen($nome) > 120) {
            $erro = 'O nome informado é muito longo.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erro = 'Por favor, informe um endereço de e-mail válido.';
        } elseif (($msg_senha = farol_senha_invalida($senha)) !== null) {
            $erro = $msg_senha;
        } elseif ($senha !== $senha_confirma) {
            $erro = 'As senhas digitadas não coincidem.';
        } elseif ($modo === 'convite' && !hash_equals($codigo_convite, $codigo_digitado)) {
            $erro = 'Código de convite inválido. Peça o código atual à coordenação da redação.';
        } elseif (!$pdo) {
            $erro = 'Banco de dados temporariamente inacessível.';
        } else {
            try {
                $stmtCheck = $pdo->prepare("SELECT id FROM usuarios WHERE email = ?");
                $stmtCheck->execute([$email]);

                if ($stmtCheck->fetch()) {
                    $erro = 'Este endereço de e-mail já possui cadastro. Faça login ou use outro.';
                } else {
                    $hash = password_hash($senha, PASSWORD_DEFAULT);
                    $papel = 'colaborador'; // novos registros sempre entram como colaboradores
                    // Convite válido libera na hora; sem convite a conta fica pendente até a coordenação aprovar.
                    $libera_agora = ($modo === 'convite');
                    $stmtIn = $pdo->prepare("INSERT INTO usuarios (nome, email, senha, papel, ativo, cadastro_pendente) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmtIn->execute([$nome, $email, $hash, $papel, $libera_agora ? 1 : 0, $libera_agora ? 0 : 1]);
                    $novoId = (int)$pdo->lastInsertId();

                    log_audit('registro_conta', 'usuarios', $novoId, $libera_agora
                        ? 'Conta criada com código de convite'
                        : 'Cadastro solicitado; aguardando aprovação');

                    $sucesso = $libera_agora
                        ? 'Sua conta foi criada com sucesso! Você já pode fazer login.'
                        : 'Cadastro recebido! A coordenação da redação vai analisar e liberar seu acesso. Você poderá entrar assim que for aprovado.';
                }
            } catch (Exception $e) {
                $erro = farol_erro_seguro($e, 'Não foi possível processar o cadastro agora. Tente novamente.');
            }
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
  <title>Solicitar acesso — O FAROL</title>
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
        <h1>Solicitar acesso ao CMS</h1>
        <p class="auth-card__sub">Junte-se à equipe editorial de O FAROL. Novas contas entram como colaborador<?= $modo === 'convite' ? ' e exigem o código de convite da redação' : ' e precisam ser aprovadas pela coordenação' ?>.</p>

        <?= ui_alerts('', (string)$erro) ?>

        <?php if (!empty($sucesso)): ?>
          <div class="alert alert--ok" role="status"><?= ui_icon('check-c') ?><div class="alert__text"><?= e(strip_tags((string)$sucesso)) ?></div></div>
          <a href="<?= BASE_URL ?>/admin/index.php" class="btn btn--primary btn--block" style="height:44px">Ir para o login</a>
        <?php elseif ($modo !== 'fechado'): ?>
          <form action="<?= BASE_URL ?>/admin/registro.php" method="POST" class="stack stack--sm">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <div class="field">
              <label class="label" for="rg-nome">Nome completo *</label>
              <input type="text" id="rg-nome" name="nome" required placeholder="Ex: Lucas Mendes" value="<?= e($_POST['nome'] ?? '') ?>" class="input">
            </div>
            <div class="field">
              <label class="label" for="rg-email">E-mail institucional *</label>
              <input type="email" id="rg-email" name="email" required placeholder="aluno@sescsenac.edu.br" value="<?= e($_POST['email'] ?? '') ?>" class="input">
            </div>
            <div class="form-grid">
              <div class="field">
                <label class="label" for="rg-senha">Senha *</label>
                <input type="password" id="rg-senha" name="senha" required placeholder="Mín. 8 caracteres, letras e números" autocomplete="new-password" class="input">
              </div>
              <div class="field">
                <label class="label" for="rg-conf">Confirmar senha *</label>
                <input type="password" id="rg-conf" name="senha_confirma" required placeholder="Repita a senha" autocomplete="new-password" class="input">
              </div>
            </div>
            <?php if ($modo === 'convite'): ?>
            <div class="field">
              <label class="label" for="rg-convite">Código de convite *</label>
              <input type="text" id="rg-convite" name="codigo_convite" required autocomplete="off" placeholder="Informado pela coordenação" class="input">
            </div>
            <?php endif; ?>
            <div style="position:absolute;left:-9999px;height:0;overflow:hidden" aria-hidden="true">
              <label for="rg-website">Não preencha este campo</label>
              <input type="text" id="rg-website" name="website" tabindex="-1" autocomplete="off">
            </div>
            <button type="submit" class="btn btn--primary btn--block" style="height:44px"><?= $modo === 'convite' ? 'Criar minha conta' : 'Solicitar acesso' ?></button>

          </form>
        <?php endif; ?>

        <div class="auth-links">
          <a href="<?= BASE_URL ?>/admin/index.php" class="link">Já tenho conta (login)</a>
          <a href="<?= BASE_URL ?>/index.php" class="muted">← Ir para o site</a>
        </div>
      </div>
    </main>
  </div>
<script>
document.addEventListener('submit', function (e) {
  var b = e.target.querySelector('button[type=submit]');
  if (b && !e.defaultPrevented) { setTimeout(function () { b.classList.add('is-loading'); }, 0); }
});
</script>
</body>
</html>
