<?php
/**
 * O FAROL - Analytics próprio e leve.
 *
 * - Visualização única = 1 leitor (hash de IP + navegador, com segredo do servidor) por matéria por dia.
 * - Ignora bots, pré-carregamentos e usuários logados no painel (editores e revisores).
 * - Não guarda IP nem dados pessoais: apenas o hash, a origem (categoria) e o tipo de dispositivo.
 */
declare(strict_types=1);

function farol_eh_bot(string $ua): bool
{
    if ($ua === '') {
        return true;
    }
    return (bool)preg_match(
        '/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|whatsapp\/|telegram|discord|preview|embedly|headless|lighthouse|pingdom|uptime|curl|wget|python-requests|httpclient|go-http|java\//i',
        $ua
    );
}

function farol_eh_prefetch(): bool
{
    $h = strtolower(
        (string)($_SERVER['HTTP_PURPOSE'] ?? '') . ' ' .
        (string)($_SERVER['HTTP_SEC_PURPOSE'] ?? '') . ' ' .
        (string)($_SERVER['HTTP_X_MOZ'] ?? '')
    );
    return str_contains($h, 'prefetch') || str_contains($h, 'prerender');
}

function farol_visitante_hash(): string
{
    return hash('sha256', farol_segredo() . '|' . client_ip() . '|' . (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

function farol_dispositivo(string $ua): string
{
    if (preg_match('/ipad|tablet|kindle|silk/i', $ua)) {
        return 'tablet';
    }
    if (preg_match('/mobi|android|iphone|ipod|windows phone/i', $ua)) {
        return 'mobile';
    }
    return 'desktop';
}

/** Classifica a origem da visita: whatsapp, instagram, facebook, x, busca, interno, direto, outros. */
function farol_origem_visita(): string
{
    $src = strtolower(trim((string)($_GET['utm_source'] ?? $_GET['src'] ?? '')));
    if ($src !== '') {
        return match (true) {
            in_array($src, ['wa', 'whatsapp'], true)                  => 'whatsapp',
            in_array($src, ['ig', 'instagram'], true)                 => 'instagram',
            in_array($src, ['fb', 'facebook'], true)                  => 'facebook',
            in_array($src, ['x', 'twitter', 'tw'], true)              => 'x',
            in_array($src, ['google', 'bing', 'busca', 'search'], true) => 'busca',
            default                                                   => 'outros',
        };
    }
    $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
    if ($ref === '') {
        return 'direto';
    }
    $host = strtolower((string)parse_url($ref, PHP_URL_HOST));
    if ($host === '') {
        return 'direto';
    }
    $meu = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
    if ($meu !== '' && $host === $meu) {
        return 'interno';
    }
    return match (true) {
        (bool)preg_match('/(^|\.)(wa\.me|whatsapp\.com)$/', $host)              => 'whatsapp',
        (bool)preg_match('/(^|\.)(instagram\.com|l\.instagram\.com)$/', $host)  => 'instagram',
        (bool)preg_match('/(^|\.)(facebook\.com|fb\.com|l\.facebook\.com)$/', $host) => 'facebook',
        (bool)preg_match('/(^|\.)(twitter\.com|x\.com|t\.co)$/', $host)         => 'x',
        (bool)preg_match('/(^|\.)(google\.[a-z.]+|bing\.com|duckduckgo\.com|yahoo\.com|ecosia\.org)$/', $host) => 'busca',
        default                                                                 => 'outros',
    };
}

function farol_rotulo_origem(string $o): string
{
    return match ($o) {
        'whatsapp'  => 'WhatsApp',
        'instagram' => 'Instagram',
        'facebook'  => 'Facebook',
        'x'         => 'X (Twitter)',
        'busca'     => 'Buscadores',
        'interno'   => 'Navegação interna',
        'direto'    => 'Acesso direto',
        default     => 'Outros sites',
    };
}

/**
 * Registra a visualização de uma matéria publicada. Retorna true se contou como nova (única).
 */
function farol_registrar_visualizacao(PDO $pdo, int $noticia_id): bool
{
    if ($noticia_id <= 0 || is_logged_in()) {
        return false;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return false;
    }
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (farol_eh_bot($ua) || farol_eh_prefetch()) {
        return false;
    }

    $tentativas = 0;
    while ($tentativas < 2) {
        $tentativas++;
        try {
            $st = $pdo->prepare("INSERT IGNORE INTO visualizacoes_log (noticia_id, visitante, dia, origem, dispositivo, visto_em) VALUES (?, ?, CURDATE(), ?, ?, NOW())");
            $st->execute([$noticia_id, farol_visitante_hash(), farol_origem_visita(), farol_dispositivo($ua)]);
            if ($st->rowCount() === 1) {
                $pdo->prepare("UPDATE noticias SET visualizacoes = visualizacoes + 1 WHERE id = ?")->execute([$noticia_id]);
                if (random_int(1, 300) === 1) {
                    $pdo->exec("DELETE FROM visualizacoes_log WHERE dia < DATE_SUB(CURDATE(), INTERVAL 400 DAY)");
                }
                return true;
            }
            return false;
        } catch (PDOException $e) {
            // Tabela ainda não criada: aplica a atualização de estrutura e tenta de novo.
            if ($tentativas === 1 && ($e->getCode() === '42S02' || str_contains($e->getMessage(), "doesn't exist"))) {
                farol_garantir_schema();
                continue;
            }
            error_log('[O Farol] Falha ao registrar visualização: ' . $e->getMessage());
            return false;
        }
    }
    return false;
}

/** Registra uma busca feita no portal (para o relatório de termos mais pesquisados). */
function farol_registrar_busca(PDO $pdo, string $termo, int $resultados): void
{
    $termo = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $termo) ?? ''), 'UTF-8');
    $termo = mb_substr($termo, 0, 120, 'UTF-8');
    if ($termo === '' || mb_strlen($termo, 'UTF-8') < 2) {
        return;
    }
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (farol_eh_bot($ua) || is_logged_in()) {
        return;
    }
    try {
        $pdo->prepare("INSERT INTO buscas_log (termo, resultados, visitante, criado_em) VALUES (?, ?, ?, NOW())")
            ->execute([$termo, $resultados, farol_visitante_hash()]);
    } catch (Throwable $e) {
        // Estatística é opcional: nunca derruba a busca.
    }
}
