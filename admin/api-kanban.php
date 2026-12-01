<?php
/**
 * O FAROL — API do Quadro editorial: move uma matéria de status respeitando papel e checklist.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';

require_login();
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'erro' => 'Método não permitido.']);
    exit;
}
if (!verify_csrf($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'erro' => 'Sessão expirada. Recarregue a página.']);
    exit;
}

$pdo = getDBConnection();
if (!$pdo) {
    echo json_encode(['ok' => false, 'erro' => 'Banco de dados inacessível.']);
    exit;
}

$id = (int)($_POST['id'] ?? 0);
$status = (string)($_POST['status'] ?? '');
$forcar = ($_POST['forcar'] ?? '') === '1';

try {
    $res = farol_mudar_status($pdo, $id, $status, $forcar);
    if (!empty($res['ok'])) {
        $dados = farol_checklist_dados($pdo, $id);
        $resumo = $dados ? farol_checklist_resumo(farol_checklist($dados)) : null;
        $res['checklist'] = $resumo ? ['ok' => $resumo['ok'], 'total' => $resumo['total'], 'bloqueios' => count($resumo['bloqueios'])] : null;
        $res['rotulo'] = farol_rotulo_status($status);
    }
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'erro' => farol_erro_seguro($e, 'Não foi possível mover a matéria.')], JSON_UNESCAPED_UNICODE);
}
