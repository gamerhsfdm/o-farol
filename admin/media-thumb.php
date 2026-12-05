<?php
/**
 * O FAROL — Miniatura leve de uma imagem da biblioteca (gerada sob demanda e guardada em storage/thumbs).
 * Uso: media-thumb.php?id=12&w=480
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';

require_login();

$pdo = getDBConnection();
$id = (int)($_GET['id'] ?? 0);
$w = (int)($_GET['w'] ?? 480);
$caminho = '';
if ($pdo && $id > 0) {
    try {
        $st = $pdo->prepare("SELECT caminho, tipo_mime FROM media_library WHERE id = ?");
        $st->execute([$id]);
        $m = $st->fetch();
        if ($m && str_starts_with((string)$m['tipo_mime'], 'image/')) {
            $caminho = (string)$m['caminho'];
        }
    } catch (Throwable $e) {
        error_log('[O Farol] media-thumb: ' . $e->getMessage());
    }
}

if ($caminho === '') {
    http_response_code(404);
    exit;
}

$thumb = farol_midia_thumb($caminho, $w);
if ($thumb !== null) {
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($thumb));
    header('Cache-Control: private, max-age=604800');
    header('X-Content-Type-Options: nosniff');
    readfile($thumb);
    exit;
}

// Sem GD ou formato inesperado: cai para o arquivo original, se existir.
$norm = farol_midia_norm($caminho);
if (str_starts_with($norm, 'uploads/') && is_file(__DIR__ . '/../' . $norm)) {
    header('Location: ' . BASE_URL . '/' . $norm);
    exit;
}
http_response_code(404);
