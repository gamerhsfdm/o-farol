<?php
/**
 * O FAROL — Similaridade do texto com as matérias já existentes no próprio jornal.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';

require_login();
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !verify_csrf($_POST['csrf_token'] ?? '')) {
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
$html = mb_substr((string)($_POST['conteudo'] ?? ''), 0, 80000);

try {
    $r = farol_similaridade($pdo, $html, $id);
    $matches = array_map(static fn($m) => $m + ['url' => BASE_URL . '/admin/editor.php?id=' . $m['id']], $r['matches']);
    echo json_encode(['ok' => true, 'max' => $r['max'], 'curto' => $r['curto'], 'matches' => $matches], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'erro' => farol_erro_seguro($e, 'Não foi possível verificar a originalidade.')], JSON_UNESCAPED_UNICODE);
}
