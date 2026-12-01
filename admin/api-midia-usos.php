<?php
/**
 * O FAROL — Onde uma imagem da biblioteca está sendo usada (consulta sob demanda).
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';

require_login();
header('Content-Type: application/json; charset=utf-8');

$pdo = getDBConnection();
$id = (int)($_GET['id'] ?? 0);
if (!$pdo || $id <= 0) {
    echo json_encode(['ok' => false, 'usos' => []]);
    exit;
}

try {
    $st = $pdo->prepare("SELECT caminho FROM media_library WHERE id = ?");
    $st->execute([$id]);
    $caminho = (string)$st->fetchColumn();
    $destinos = [
        'noticias' => '/admin/editor.php?id=', 'autores' => '/admin/autores.php', 'edicoes' => '/admin/edicoes.php',
        'clube_livro' => '/admin/clube-livro.php', 'flagrantes_semana' => '/admin/flagrantes.php',
    ];
    $usos = [];
    foreach (farol_midia_usos($pdo, $caminho) as $u) {
        $base = $destinos[$u['tabela']] ?? '';
        $usos[] = [
            'tipo' => $u['tipo'],
            'titulo' => $u['titulo'],
            'url' => $base !== '' ? BASE_URL . $base . ($u['tabela'] === 'noticias' ? (int)$u['id'] : '') : '',
        ];
    }
    echo json_encode(['ok' => true, 'usos' => $usos], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'usos' => [], 'erro' => farol_erro_seguro($e, 'Falha ao consultar usos.')], JSON_UNESCAPED_UNICODE);
}
