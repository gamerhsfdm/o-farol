<?php
/**
 * O FAROL — Correções e atualizações públicas de uma matéria publicada.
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
require_perm('correcoes.publicar', true);

$pdo = getDBConnection();
if (!$pdo) {
    echo json_encode(['ok' => false, 'erro' => 'Banco de dados inacessível.']);
    exit;
}

$acao = (string)($_POST['acao'] ?? '');
$noticia_id = (int)($_POST['noticia_id'] ?? 0);

try {
    $st = $pdo->prepare("SELECT id, titulo, status FROM noticias WHERE id = ?");
    $st->execute([$noticia_id]);
    $n = $st->fetch();
    if (!$n) {
        echo json_encode(['ok' => false, 'erro' => 'Matéria não encontrada.']);
        exit;
    }

    if ($acao === 'adicionar') {
        $tipo = ($_POST['tipo'] ?? 'correcao') === 'atualizacao' ? 'atualizacao' : 'correcao';
        $texto = trim((string)($_POST['texto'] ?? ''));
        if ($n['status'] !== 'publicado') {
            echo json_encode(['ok' => false, 'erro' => 'Só matérias publicadas recebem correções ou atualizações públicas.']);
            exit;
        }
        if (mb_strlen($texto) < 10 || mb_strlen($texto) > 1000) {
            echo json_encode(['ok' => false, 'erro' => 'Descreva a correção ou atualização em 10 a 1000 caracteres.']);
            exit;
        }
        $pdo->prepare("INSERT INTO noticia_correcoes (noticia_id, tipo, texto, criado_por) VALUES (?, ?, ?, ?)")->execute([$noticia_id, $tipo, $texto, user_id() ?: null]);
        $pdo->prepare("UPDATE noticias SET atualizado_em = NOW() WHERE id = ?")->execute([$noticia_id]);
        log_audit('correcao_publicada', 'noticias', $noticia_id, ($tipo === 'correcao' ? 'Correção' : 'Atualização') . " em '" . mb_substr((string)$n['titulo'], 0, 80) . "': " . mb_substr($texto, 0, 120));
    } elseif ($acao === 'remover') {
        $cid = (int)($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM noticia_correcoes WHERE id = ? AND noticia_id = ?")->execute([$cid, $noticia_id]);
        log_audit('correcao_removida', 'noticias', $noticia_id, "Registro público #{$cid} removido de '" . mb_substr((string)$n['titulo'], 0, 80) . "'");
    }

    $lista = $pdo->prepare("SELECT c.id, c.tipo, c.texto, c.criado_em, u.nome AS autor FROM noticia_correcoes c LEFT JOIN usuarios u ON u.id = c.criado_por WHERE c.noticia_id = ? ORDER BY c.criado_em DESC, c.id DESC");
    $lista->execute([$noticia_id]);
    $itens = array_map(static fn($c) => [
        'id' => (int)$c['id'], 'tipo' => $c['tipo'], 'texto' => $c['texto'],
        'data' => ui_date_simple((string)$c['criado_em']), 'autor' => $c['autor'] ?: 'Redação',
    ], $lista->fetchAll());
    echo json_encode(['ok' => true, 'itens' => $itens], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'erro' => farol_erro_seguro($e, 'Não foi possível salvar o registro.')], JSON_UNESCAPED_UNICODE);
}
