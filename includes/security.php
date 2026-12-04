<?php
/**
 * O FAROL - Utilitários de segurança: IP, senhas, erros seguros, revalidação de sessão,
 * limite de tentativas e leitura de configurações.
 */
declare(strict_types=1);

/** Erro de validação com mensagem própria para o usuário (diferente de falhas técnicas). */
class FarolValidacao extends Exception
{
}

/** IP do cliente. Usa só REMOTE_ADDR (cabeçalhos X-Forwarded-* podem ser forjados). */
function client_ip(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function farol_debug(): bool
{
    return strtolower((string)getenv('APP_DEBUG')) === 'true';
}

/**
 * Registra o erro técnico no log do servidor e devolve uma mensagem segura para a tela.
 * Detalhes só aparecem para administradores quando APP_DEBUG=true.
 */
function farol_erro_seguro(Throwable $e, string $mensagem = 'Não foi possível concluir a operação. Tente novamente.'): string
{
    error_log('[O Farol] ' . get_class($e) . ': ' . $e->getMessage() . ' em ' . basename($e->getFile()) . ':' . $e->getLine());
    if (farol_debug() && ($_SESSION['usuario_papel'] ?? '') === 'admin') {
        return $mensagem . ' (' . $e->getMessage() . ')';
    }
    return $mensagem;
}

/** Valida a força mínima da senha. Retorna a mensagem de erro ou null se estiver ok. */
function farol_senha_invalida(string $senha): ?string
{
    if (strlen($senha) < 8) {
        return 'A senha deve ter no mínimo 8 caracteres.';
    }
    if (!preg_match('/[A-Za-z]/', $senha) || !preg_match('/\d/', $senha)) {
        return 'A senha deve combinar letras e números.';
    }
    return null;
}

/** Lê uma configuração institucional (tabela configuracoes). */
function farol_config(string $chave, string $padrao = ''): string
{
    $s = get_site_settings();
    return isset($s[$chave]) && $s[$chave] !== null ? (string)$s[$chave] : $padrao;
}

/** Grava uma configuração e invalida o cache em memória apenas para as próximas requisições. */
function farol_config_salvar(PDO $pdo, string $chave, string $valor): void
{
    $st = $pdo->prepare("INSERT INTO configuracoes (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
    $st->execute([$chave, $valor]);
}

/**
 * Segredo da aplicação (usado para gerar hashes de visitante). Criado uma única vez.
 */
function farol_segredo(): string
{
    static $segredo = null;
    if ($segredo !== null) {
        return $segredo;
    }
    $env = (string)getenv('APP_KEY');
    if ($env !== '') {
        return $segredo = $env;
    }
    $pdo = getDBConnection();
    if ($pdo) {
        try {
            $v = $pdo->query("SELECT valor FROM configuracoes WHERE chave = 'app_segredo'")->fetchColumn();
            if (is_string($v) && strlen($v) >= 32) {
                return $segredo = $v;
            }
            $novo = bin2hex(random_bytes(32));
            farol_config_salvar($pdo, 'app_segredo', $novo);
            return $segredo = $novo;
        } catch (Throwable $e) {
            // cai para o valor derivado abaixo
        }
    }
    return $segredo = hash('sha256', __DIR__ . php_uname('n'));
}

/**
 * Quantas ocorrências de uma ação de auditoria houve para este IP na janela informada.
 */
function farol_contar_eventos_ip(string $acao, int $minutos): int
{
    $pdo = getDBConnection();
    if (!$pdo) {
        return 0;
    }
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM logs_auditoria WHERE acao = ? AND ip = ? AND criado_em >= DATE_SUB(NOW(), INTERVAL " . (int)$minutos . " MINUTE)");
        $st->execute([$acao, client_ip()]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/** Destrói a sessão por completo (logout / conta desativada / expirada). */
function farol_encerrar_sessao(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', (bool)$p['secure'], (bool)$p['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Revalida a sessão: expira por inatividade e, a cada 60 s, confere no banco se o usuário
 * continua ativo e atualiza o papel (mudança de papel vale na hora, sem novo login).
 */
function farol_revalidar_sessao(): void
{
    $agora = time();
    $limite_inatividade = 4 * 3600;
    $ultima = (int)($_SESSION['_ultima_atividade'] ?? $agora);
    if ($agora - $ultima > $limite_inatividade) {
        farol_encerrar_sessao();
        header('Location: ' . BASE_URL . '/admin/index.php?motivo=expirado');
        exit;
    }
    $_SESSION['_ultima_atividade'] = $agora;

    if ($agora - (int)($_SESSION['_revalidado_em'] ?? 0) < 60) {
        return;
    }
    $pdo = getDBConnection();
    if (!$pdo) {
        return;
    }
    try {
        $st = $pdo->prepare("SELECT ativo, papel, nome, senha_alterada_em FROM usuarios WHERE id = ? LIMIT 1");
        $st->execute([user_id()]);
        $u = $st->fetch();
        if (!$u || !(int)$u['ativo']) {
            farol_encerrar_sessao();
            header('Location: ' . BASE_URL . '/admin/index.php?motivo=desativado');
            exit;
        }
        if (isset($_SESSION['usuario_senha_alterada_em']) && (string)($u['senha_alterada_em'] ?? '') !== (string)$_SESSION['usuario_senha_alterada_em']) {
            farol_encerrar_sessao();
            header('Location: ' . BASE_URL . '/admin/index.php?motivo=senha');
            exit;
        }
        $_SESSION['usuario_papel'] = $u['papel'];
        $_SESSION['usuario_nome']  = $u['nome'];
        $_SESSION['_revalidado_em'] = $agora;
    } catch (Throwable $e) {
        // falha de banco não derruba a sessão
    }
}

/** Cabeçalhos de segurança básicos para todas as respostas HTML. */
function farol_cabecalhos_seguranca(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}

/** Slug único na tabela noticias (acrescenta -2, -3... se já existir). */
function farol_slug_unico(PDO $pdo, string $slug, int $ignorar_id = 0): string
{
    $base = $slug !== '' ? $slug : 'materia';
    $candidato = $base;
    $i = 2;
    while (true) {
        $st = $pdo->prepare("SELECT id FROM noticias WHERE slug = ? AND id <> ? LIMIT 1");
        $st->execute([$candidato, $ignorar_id]);
        if (!$st->fetchColumn()) {
            return $candidato;
        }
        $candidato = $base . '-' . $i++;
        if ($i > 200) {
            return $base . '-' . bin2hex(random_bytes(3));
        }
    }
}


/** Data/hora curta em pt-BR (d/m/Y H:i) para respostas JSON que não carregam o admin/ui.php. */
function ui_date_simple(string $datetime): string
{
    $ts = strtotime($datetime);
    return $ts === false ? '' : date('d/m/Y H:i', $ts);
}

/**
 * Lê uma ação enviada por botão POST do painel (valor "acao:id").
 * Retorna null se não houve envio desse tipo; csrf_ok diz se o token é válido.
 */
function farol_acao_post(): ?array
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_POST['acao_post'])) {
        return null;
    }
    $partes = explode(':', (string)$_POST['acao_post'], 2);
    return [
        'acao' => preg_replace('/[^a-z_]/', '', (string)$partes[0]),
        'id' => (int)($partes[1] ?? 0),
        'csrf_ok' => verify_csrf((string)($_POST['csrf_token'] ?? '')),
    ];
}

/** Guarda um aviso para a próxima página (padrão "enviar, redirecionar, mostrar"). */
function farol_flash(string $tipo, string $msg): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['_flash'][$tipo] = $msg;
    }
}

/** Preenche $ok / $erro com o aviso guardado (e apaga). Não altera se não houver aviso. */
function farol_flash_ler(&$ok, &$erro): void
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    if (!empty($f['ok'])) {
        $ok = (string)$f['ok'];
    }
    if (!empty($f['erro'])) {
        $erro = (string)$f['erro'];
    }
}

/** Redireciona (GET) para a mesma página, para que F5 não repita a ação. */
function farol_redirecionar_mesma_pagina(): void
{
    $alvo = str_replace(["\r", "\n"], '', (string)($_SERVER['REQUEST_URI'] ?? ''));
    if (!preg_match('#^/(?!/)#', $alvo)) {
        $alvo = BASE_URL . '/admin/';
    }
    header('Location: ' . $alvo);
    exit;
}