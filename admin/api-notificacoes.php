<?php
/**
 * O FAROL - Endpoint de contagens de notificações ao vivo (somente leitura)
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';

require_login();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$pdo = getDBConnection();
$out = [
    'pautas'      => 0,
    'comentarios' => 0,
    'revisao'     => 0,
    'cadastros'   => 0,
    'atrasadas'   => 0,
    'total'       => 0,
];

if ($pdo) {
    if (can('pautas.gerenciar')) {
        try {
            $out['pautas'] = (int)$pdo->query("SELECT COUNT(*) FROM pautas_sugestoes WHERE status = 'pendente'")->fetchColumn();
        } catch (Throwable $e) {}
        try {
            $out['atrasadas'] = (int)$pdo->query("SELECT COUNT(*) FROM pautas_sugestoes p LEFT JOIN noticias n ON n.id = p.noticia_id WHERE p.prazo IS NOT NULL AND p.prazo < CURDATE() AND p.status = 'aprovada' AND (n.id IS NULL OR n.status NOT IN ('publicado','arquivado'))")->fetchColumn();
        } catch (Throwable $e) {}
    }
    if (can('comentarios.moderar')) {
        try {
            $out['comentarios'] = (int)$pdo->query("SELECT COUNT(*) FROM comentarios WHERE status = 'pendente'")->fetchColumn();
        } catch (Throwable $e) {}
    }
    if (can('noticias.revisar') || can('noticias.publicar')) {
        try {
            $out['revisao'] = (int)$pdo->query("SELECT COUNT(*) FROM noticias WHERE status = 'revisao'")->fetchColumn();
        } catch (Throwable $e) {}
    }
    if (can('usuarios.gerenciar')) {
        try {
            $out['cadastros'] = (int)$pdo->query("SELECT COUNT(*) FROM usuarios WHERE ativo = 0")->fetchColumn();
        } catch (Throwable $e) {}
    }
}

$out['total'] = $out['pautas'] + $out['comentarios'] + $out['revisao'] + $out['cadastros'] + $out['atrasadas'];
echo json_encode($out, JSON_UNESCAPED_UNICODE);
