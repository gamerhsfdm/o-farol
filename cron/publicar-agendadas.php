<?php
/**
 * O FAROL — Publicação automática de notícias agendadas
 *
 * Uso recomendado (a cada minuto):   * * * * * php /caminho/o-farol/cron/publicar-agendadas.php
 * Acesso web (opcional): defina CRON_SECRET no .env e chame  cron/publicar-agendadas.php?secret=SEU_SEGREDO
 * Sem CRON_SECRET configurado, o acesso pela web é bloqueado.
 */
declare(strict_types=1);

$cli = PHP_SAPI === 'cli';

require_once __DIR__ . '/../includes/functions.php';

if (!$cli) {
    $esperado = (string)getenv('CRON_SECRET');
    $enviado = (string)($_GET['secret'] ?? '');
    if ($esperado === '' || !hash_equals($esperado, $enviado)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['erro' => 'Acesso não autorizado ao script cron']);
        exit;
    }
}

$pdo = getDBConnection();
if (!$pdo) {
    if ($cli) {
        echo "[CRON " . date('Y-m-d H:i:s') . "] Erro: banco de dados inacessível.\n";
    }
    exit(1);
}

try {
    $publicadas = farol_publicar_agendadas($pdo, true);
    $total = count($publicadas);
    if ($cli) {
        echo "[CRON " . date('Y-m-d H:i:s') . "] " . ($total === 0
            ? "Nenhuma matéria agendada para publicação no momento.\n"
            : "{$total} matéria(s) publicada(s): " . implode(', ', $publicadas) . "\n");
    } else {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['sucesso' => true, 'total' => $total, 'publicadas' => $publicadas], JSON_UNESCAPED_UNICODE);
    }
} catch (Exception $e) {
    error_log('[O Farol][cron] ' . $e->getMessage());
    if ($cli) {
        echo "[CRON " . date('Y-m-d H:i:s') . "] Erro na execução (veja o log do servidor).\n";
    }
    exit(1);
}
