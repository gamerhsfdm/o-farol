<?php
/**
 * O FAROL - Cliente mínimo do Gemini para ferramentas de qualidade editorial.
 * (O assistente de geração em admin/api-ai-assistant.php segue com seu próprio cliente.)
 */
declare(strict_types=1);

function farol_ia_chave(): string
{
    return trim((string)getenv('GEMINI_API_KEY'));
}

/**
 * Envia um prompt e devolve o texto. Tenta modelos alternativos em caso de alta demanda.
 *
 * @return array{ok:bool,texto?:string,erro?:string}
 */
function farol_ia_gerar(string $prompt, bool $json = true, int $timeout = 40): array
{
    $chave = farol_ia_chave();
    if ($chave === '' || $chave === 'sua_chave_gemini_aqui') {
        return ['ok' => false, 'erro' => 'A chave da IA não está configurada. Adicione GEMINI_API_KEY ao arquivo .env.'];
    }
    $gen = ['temperature' => 0.2, 'maxOutputTokens' => 4096];
    if ($json) {
        $gen['responseMimeType'] = 'application/json';
    }
    $payload = json_encode(['contents' => [['parts' => [['text' => $prompt]]]], 'generationConfig' => $gen], JSON_UNESCAPED_UNICODE);
    $erro = 'Não foi possível conectar ao serviço de IA.';
    foreach (['gemini-3.8-flash', 'gemini-3.5-flash-lite', 'gemini-2.5-flash-lite'] as $i => $modelo) {
        if ($i > 0) {
            usleep(400000);
        }
        $ctx = stream_context_create([
            'http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\nUser-Agent: OFarol-Editorial/1.0\r\n", 'content' => $payload, 'timeout' => $timeout, 'ignore_errors' => true],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $raw = @file_get_contents('https://generativelanguage.googleapis.com/v1beta/models/' . $modelo . ':generateContent?key=' . urlencode($chave), false, $ctx);
        if ($raw === false || $raw === '') {
            continue;
        }
        $code = 200;
        foreach (($http_response_header ?? []) as $h) {
            if (preg_match('/^HTTP\/\d+\.?\d*\s+(\d+)/i', $h, $m)) {
                $code = (int)$m[1];
            }
        }
        $resp = json_decode($raw, true);
        if (in_array($code, [404, 429, 500, 503], true)) {
            $erro = in_array($code, [429, 503], true) ? 'O serviço de IA está com alta demanda. Tente novamente em instantes.' : 'O serviço de IA está indisponível no momento.';
            continue;
        }
        if ($code !== 200) {
            return ['ok' => false, 'erro' => 'O serviço de IA recusou a solicitação (código ' . $code . ').'];
        }
        $texto = '';
        foreach (($resp['candidates'][0]['content']['parts'] ?? []) as $parte) {
            if (empty($parte['thought']) && isset($parte['text'])) {
                $texto .= $parte['text'];
            }
        }
        $texto = trim($texto);
        if ($texto !== '') {
            return ['ok' => true, 'texto' => $texto];
        }
        $erro = 'A IA não devolveu resultado para este texto.';
    }
    return ['ok' => false, 'erro' => $erro];
}
