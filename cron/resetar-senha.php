<?php
/**
 * O FAROL — Redefinição de senha de emergência (somente linha de comando).
 *
 * Uso:  php cron/resetar-senha.php email@exemplo.com "NovaSenha123"
 * Substitui o antigo reset_admin.php (que ficava acessível pelo navegador).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/functions.php';

$email = mb_strtolower(trim((string)($argv[1] ?? '')));
$senha = (string)($argv[2] ?? '');

if ($email === '' || $senha === '') {
    fwrite(STDERR, "Uso: php cron/resetar-senha.php email@exemplo.com \"NovaSenha123\"\n");
    exit(1);
}
if (($msg = farol_senha_invalida($senha)) !== null) {
    fwrite(STDERR, $msg . "\n");
    exit(1);
}

$pdo = getDBConnection();
if (!$pdo) {
    fwrite(STDERR, "Banco de dados inacessível.\n");
    exit(1);
}

$st = $pdo->prepare("UPDATE usuarios SET senha = ?, ativo = 1, cadastro_pendente = 0, trocar_senha = 0, tentativas_falhas = 0, bloqueado_ate = NULL, senha_alterada_em = NOW() WHERE email = ?");
$st->execute([password_hash($senha, PASSWORD_DEFAULT), $email]);

if ($st->rowCount() === 0) {
    fwrite(STDERR, "Nenhum usuário encontrado com o e-mail {$email}.\n");
    exit(1);
}
echo "Senha redefinida para {$email}. A conta foi reativada e desbloqueada.\n";
