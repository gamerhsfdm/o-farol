<?php
/**
 * O FAROL — Backup automático (somente linha de comando).
 *
 * Exemplos (cron do servidor):
 *   0 3 * * *  php /caminho/o-farol/cron/backup.php            # banco, todo dia às 3h
 *   0 4 * * 0  php /caminho/o-farol/cron/backup.php completo   # banco + uploads, aos domingos
 * Mantém os N backups mais recentes (configurável em Admin > Backup e saúde).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/functions.php';

$tipo = ($argv[1] ?? 'db') === 'completo' ? 'completo' : 'db';
$pdo = getDBConnection();
if (!$pdo) {
    fwrite(STDERR, "[BACKUP " . date('Y-m-d H:i:s') . "] Banco de dados inacessível.\n");
    exit(1);
}

$res = farol_gerar_backup($pdo, $tipo);
if (!$res['ok']) {
    fwrite(STDERR, "[BACKUP " . date('Y-m-d H:i:s') . "] Falhou: " . ($res['erro'] ?? 'erro desconhecido') . "\n");
    exit(1);
}
$removidos = farol_limpar_backups_antigos((int)farol_config('backup_manter', '10'));
echo "[BACKUP " . date('Y-m-d H:i:s') . "] {$res['arquivo']} (" . farol_formatar_bytes((int)$res['tamanho']) . "); {$removidos} antigo(s) removido(s).\n";
