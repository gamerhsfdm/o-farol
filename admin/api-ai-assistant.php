<?php
/**
 * O FAROL - Assistente Editorial com IA
 * Endpoint seguro: recebe contexto do frontend, chama a API Gemini e retorna sugestões.
 * Chave de API nunca exposta ao frontend.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/ui.php';

// Apenas usuários autenticados
require_login();

// Limite de uso por usuário (protege a cota da chave): 30 chamadas a cada 10 minutos
$_SESSION['_ia_chamadas'] = array_values(array_filter((array)($_SESSION['_ia_chamadas'] ?? []), static fn($t) => $t > time() - 600));
if (count($_SESSION['_ia_chamadas']) >= 30) {
    http_response_code(429);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['sucesso' => false, 'erro' => 'Muitas solicitações ao assistente. Aguarde alguns minutos.'], JSON_UNESCAPED_UNICODE);
    exit;
}
$_SESSION['_ia_chamadas'][] = time();

// Apenas POST com JSON
header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['erro' => 'Método não permitido.']);
    exit;
}

// Lê o corpo da requisição
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['erro' => 'Dados inválidos.']);
    exit;
}

// Valida CSRF
$csrf = $input['csrf_token'] ?? '';
if (!verify_csrf($csrf)) {
    http_response_code(403);
    echo json_encode(['erro' => 'Token de segurança inválido. Recarregue a página.']);
    exit;
}

// Parâmetros esperados
$tipo_conteudo   = trim($input['tipo_conteudo']   ?? '');   // titulo, subtitulo, descricao, manchete, chamada, keywords, resumo, apresentacao, reportagem_completa
$assunto         = trim($input['assunto']          ?? '');   // contexto principal
$informacoes     = trim($input['informacoes']      ?? '');   // detalhes adicionais
$estilo          = trim($input['estilo']           ?? 'jornalistico'); // estilo editorial
$texto_existente = trim($input['texto_existente']  ?? '');   // para modo aprimoramento
$modo            = trim($input['modo']             ?? 'gerar'); // 'gerar' ou 'aprimorar'
$tamanho         = trim($input['tamanho']          ?? 'media'); // para reportagem_completa
$tom             = trim($input['tom']              ?? 'neutro'); // para reportagem_completa

// Contexto do jornal (passado pelo frontend, lido do formulário)
$nome_jornal  = trim($input['nome_jornal']  ?? 'O Farol');
$publico_alvo = trim($input['publico_alvo'] ?? 'estudantes e comunidade escolar');
$cidade       = trim($input['cidade']       ?? '');
$tema_edicao  = trim($input['tema_edicao']  ?? '');

// Validação básica
if (empty($tipo_conteudo)) {
    http_response_code(400);
    echo json_encode(['erro' => 'Tipo de conteúdo não informado.']);
    exit;
}
if ($modo === 'gerar' && empty($assunto)) {
    http_response_code(400);
    echo json_encode(['erro' => 'Informe o assunto ou contexto para a geração.']);
    exit;
}
if ($modo === 'aprimorar' && empty($texto_existente)) {
    http_response_code(400);
    echo json_encode(['erro' => 'Nenhum texto fornecido para aprimoramento.']);
    exit;
}

// Chave da API — lida de variável de ambiente ou arquivo .env (nunca hardcoded)
$api_key = getenv('GEMINI_API_KEY') ?: '';
if (empty($api_key)) {
    // Tenta ler do arquivo .env na raiz do projeto
    $env_file = __DIR__ . '/../.env';
    if (is_file($env_file)) {
        $linhas = file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($linhas as $linha) {
            if (str_starts_with($linha, 'GEMINI_API_KEY=')) {
                $api_key = trim(substr($linha, strlen('GEMINI_API_KEY=')));
                break;
            }
        }
    }
}

if (empty($api_key)) {
    http_response_code(503);
    echo json_encode([
        'erro' => 'Chave da API de IA não configurada. Adicione GEMINI_API_KEY ao arquivo .env do projeto.',
        'ajuda' => 'Edite o arquivo .env na raiz do projeto e adicione: GEMINI_API_KEY=sua_chave_aqui'
    ]);
    exit;
}

// ---- Mapas de rótulos ----
$rotulos_tipo = [
    'titulo'        => 'Título do jornal',
    'subtitulo'     => 'Subtítulo institucional',
    'descricao'     => 'Descrição da edição',
    'manchete'      => 'Manchete principal',
    'chamada'       => 'Chamada de capa',
    'keywords'      => 'Palavras-chave',
    'resumo'        => 'Resumo editorial',
    'apresentacao'  => 'Texto de apresentação',
    'meta_desc'     => 'Meta description (SEO)',
    'chapeu'        => 'Chapéu editorial',
    'citacao'       => 'Citação em destaque (pull quote)',
    'titulo_noticia'    => 'Título da notícia/reportagem',
    'subtitulo_noticia' => 'Subtítulo da reportagem',
    'enquete_pergunta'  => 'Pergunta da enquete',
    'enquete_descricao' => 'Contexto/descrição da enquete',
    'enquete_completa'  => 'Enquete completa',
    'checagem_fontes'   => 'Checagem de fontes e afirmações',
    'acessibilidade_midia' => 'Descrição acessível de mídia',
    'roteiro_entrevista'   => 'Roteiro de entrevista',
    'lide'                 => 'Lide jornalístico (primeiro parágrafo)',
    'legenda_foto'         => 'Legenda jornalística de foto',
    'revisao_editorial'    => 'Revisão editorial construtiva',
    'seo_completo'         => 'Pacote SEO (Meta description + Palavras-chave)',
];

$rotulos_estilo = [
    'jornalistico'   => 'Jornalístico e profissional',
    'informativo'    => 'Informativo e objetivo',
    'criativo'       => 'Criativo e impactante',
    'formal'         => 'Formal e institucional',
    'popular'        => 'Popular e acessível',
    'investigativo'  => 'Investigativo',
    'didatico'       => 'Didático e educativo',
    'entrevista'     => 'Entrevista / Perfil',
    'opiniao'        => 'Artigo de opinião / Editorial',
    'cronica'        => 'Crônica escolar',
    'redes_sociais'  => 'Direto para redes sociais / WhatsApp',
];

$rotulo_tipo   = $rotulos_tipo[$tipo_conteudo]   ?? $tipo_conteudo;
$rotulo_estilo = $rotulos_estilo[$estilo]         ?? $estilo;

$contexto_jornal = "Jornal: {$nome_jornal}";
if (!empty($publico_alvo)) $contexto_jornal .= "\nPúblico-alvo: {$publico_alvo}";
if (!empty($cidade))       $contexto_jornal .= "\nCidade/Região: {$cidade}";
if (!empty($tema_edicao))  $contexto_jornal .= "\nTema da edição: {$tema_edicao}";

/**
 * Chama a API Gemini com fallback automático entre modelos em caso de alta demanda (503/429) ou indisponibilidade (404).
 */
function chamarGeminiAPI(string $api_key, string $prompt_text, array $gen_config, int $timeout = 35): array {
    $modelos = ['gemini-3.5-flash-lite'];
    if (!isset($gen_config['responseMimeType'])) {
        $gen_config['responseMimeType'] = 'application/json';
    }
    $payload = json_encode([
        'contents' => [
            ['parts' => [['text' => $prompt_text]]]
        ],
        'generationConfig' => $gen_config,
        'safetySettings' => [
            ['category' => 'HARM_CATEGORY_HARASSMENT',        'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
            ['category' => 'HARM_CATEGORY_HATE_SPEECH',       'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
            ['category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
            ['category' => 'HARM_CATEGORY_DANGEROUS_CONTENT', 'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
        ],
    ], JSON_UNESCAPED_UNICODE);

    $ultimo_erro = 'Não foi possível conectar ao serviço de IA.';
    $ultimo_http = 502;

    foreach ($modelos as $idx => $modelo) {
        if ($idx > 0) {
            usleep(400000); // 400ms antes de tentar modelo alternativo
        }

        $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . $modelo . ':generateContent?key=' . urlencode($api_key);
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/json\r\nUser-Agent: OFarol-Editorial/1.0\r\n",
                'content'       => $payload,
                'timeout'       => $timeout,
                'ignore_errors' => true,
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);

        $http_response_header = [];
        $resp_raw = @file_get_contents($endpoint, false, $ctx);
        $http_code = 200;
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $h) {
                if (preg_match('/^HTTP\/\d+\.?\d*\s+(\d+)/i', $h, $m)) {
                    $http_code = (int)$m[1];
                }
            }
        }

        if ($resp_raw === false || empty($resp_raw)) {
            $ultimo_http = 502;
            $ultimo_erro = 'Não foi possível conectar ao serviço de IA. Verifique sua conexão.';
            continue;
        }

        $resp = json_decode($resp_raw, true);
        if (!is_array($resp)) {
            $ultimo_http = 502;
            $ultimo_erro = 'Resposta inesperada do serviço de IA. Tente novamente.';
            continue;
        }

        // Em caso de alta demanda (503/429) ou modelo indisponível (404), tenta o próximo modelo
        if (in_array($http_code, [404, 429, 500, 502, 503, 504], true)) {
            $ultimo_http = $http_code;
            $rawMsg = (string)($resp['error']['message'] ?? '');
            if ($rawMsg !== '') {
                error_log("[O Farol IA] HTTP {$http_code} ({$modelo}): {$rawMsg}");
            }
            $ultimo_erro = match ($http_code) {
                404       => 'O modelo de IA configurado está indisponível no momento.',
                429, 503  => 'Os servidores de IA estão com alta demanda no momento. Aguarde alguns segundos e tente novamente.',
                default   => 'Instabilidade temporária no serviço de IA. Tente novamente em instantes.',
            };
            continue;
        }

        if ($http_code !== 200) {
            $rawMsg = (string)($resp['error']['message'] ?? 'Erro desconhecido');
            error_log("[O Farol IA] HTTP {$http_code} ({$modelo}): {$rawMsg}");
            $msgAmigavel = match ($http_code) {
                400       => 'Não foi possível processar o texto enviado. Tente reduzir ou ajustar o conteúdo.',
                401, 403  => 'Chave de acesso à IA inválida ou sem permissão. Verifique a configuração.',
                default   => 'Não foi possível concluir a solicitação de IA no momento.',
            };
            return ['ok' => false, 'http' => 502, 'erro' => $msgAmigavel];
        }

        $parts = $resp['candidates'][0]['content']['parts'] ?? [];
        $texto = '';
        foreach ($parts as $part) {
            if (!empty($part['thought'])) {
                continue; // Ignora blocos de raciocínio interno (thinking)
            }
            if (isset($part['text'])) {
                $texto .= $part['text'];
            }
        }
        $texto = trim($texto);

        if ($texto === '') {
            $finish = $resp['candidates'][0]['finishReason'] ?? '';
            return [
                'ok'   => false,
                'http' => 200,
                'erro' => $finish === 'SAFETY'
                    ? 'O conteúdo foi bloqueado pelos filtros de segurança. Reformule o contexto e tente novamente.'
                    : 'A IA não retornou uma resposta válida. Tente novamente.'
            ];
        }

        return ['ok' => true, 'texto' => $texto, 'modelo' => $modelo];
    }

    return ['ok' => false, 'http' => ($ultimo_http === 503 || $ultimo_http === 429) ? 503 : 502, 'erro' => $ultimo_erro];
}

/**
 * Decodifica JSON retornado pela IA, limpando markdown e escapando quebras de linha literais em strings.
 */
function decodificarJsonIA(string $texto): ?array {
    $limpo = preg_replace('/^```(?:json)?\s*/i', '', trim($texto));
    $limpo = preg_replace('/\s*```\s*$/i', '', (string)$limpo);
    $limpo = trim((string)$limpo);

    $dados = json_decode($limpo, true);
    if (is_array($dados)) {
        return $dados;
    }

    // Corrige quebras de linha/tabs literais dentro de strings JSON (comum quando há HTML)
    $corrigido = preg_replace_callback('/"((?:\\\\.|[^"\\\\])*)"/s', static function (array $m): string {
        $conteudo = str_replace(["\r\n", "\r", "\n", "\t"], ['\\n', '\\n', '\\n', '\\t'], $m[1]);
        return '"' . $conteudo . '"';
    }, $limpo);

    if ($corrigido !== null) {
        $dados = json_decode($corrigido, true);
        if (is_array($dados)) {
            return $dados;
        }
    }

    // Fallback: extrai o bloco JSON principal do meio do texto
    $alvo = $corrigido ?? $limpo;
    if (preg_match('/\{.*"sugestoes".*\}/s', $alvo, $match)) {
        $dados = json_decode($match[0], true);
        if (is_array($dados)) {
            return $dados;
        }
    }

    return null;
}

// ============================================================
// MODO ESPECIAL: GERAR REPORTAGEM COMPLETA
// ============================================================
if ($tipo_conteudo === 'reportagem_completa') {
    $tamanho = $input['tamanho'] ?? 'media';
    $tom     = $input['tom']     ?? 'neutro';

    $palavras_map = [
        'curta'  => 'entre 200 e 350 palavras',
        'media'  => 'entre 400 e 600 palavras',
        'longa'  => 'entre 700 e 1000 palavras',
    ];
    $tom_map = [
        'neutro'       => 'neutro e factual',
        'celebrativo'  => 'celebrativo e positivo',
        'critico'      => 'crítico e reflexivo',
        'urgente'      => 'urgente, de alerta',
        'educativo'    => 'educativo e didático',
    ];

    $palavras_desc = $palavras_map[$tamanho] ?? 'entre 400 e 600 palavras';
    $tom_desc      = $tom_map[$tom]          ?? 'neutro e factual';

    $prompt_completo = <<<PROMPT
Você é um Assistente Editorial especializado em jornalismo escolar brasileiro. Sua tarefa é redigir uma reportagem jornalística completa.

CONTEXTO DO JORNAL:
{$contexto_jornal}

PAUTA / ASSUNTO:
{$assunto}

INFORMAÇÕES, FATOS E DADOS DISPONÍVEIS:
{$informacoes}

PARÂMETROS EDITORIAIS:
- Estilo: {$rotulo_estilo}
- Tom: {$tom_desc}
- Tamanho do corpo: {$palavras_desc}

REGRAS EDITORIAIS ABSOLUTAS — NUNCA VIOLE:
1. Use EXCLUSIVAMENTE as informações fornecidas acima. NUNCA invente fatos, nomes, datas, números, declarações ou citações.
2. Se as informações forem insuficientes para algum elemento, sinalize com [VERIFICAR: informação ausente] no texto.
3. Não use títulos sensacionalistas ou enganosos.
4. Escreva em português brasileiro correto e fluente.
5. Separe claramente fato de opinião.
6. O corpo deve ter parágrafos bem estruturados, com lead (quem, o quê, quando, onde, como, por quê) no primeiro parágrafo.

ESTRUTURA OBRIGATÓRIA DE SAÍDA (JSON puro, sem markdown):
{
  "sugestoes": [
    {
      "texto": "Resumo em 1 frase do que foi gerado",
      "explicacao": "Breve nota editorial sobre as escolhas feitas",
      "dados": {
        "chapeu": "CHAPÉU EM MAIÚSCULAS (máx 3 palavras, ex: PREMIAÇÃO ESTADUAL)",
        "titulo": "Título da reportagem (direto, factual, máx 10 palavras)",
        "subtitulo": "Subtítulo que complementa o título (1-2 frases curtas)",
        "keywords": "palavra1, palavra2, palavra3, palavra4, palavra5",
        "corpo_html": "<p>Lead com as informações principais (quem, o quê, quando, onde, como).</p>\n<p>Segundo parágrafo com contexto e desenvolvimento.</p>\n<h2>Intertítulo se necessário</h2>\n<p>Mais parágrafos...</p>",
        "corpo": "Versão texto puro do corpo (sem HTML)"
      }
    }
  ]
}
PROMPT;

    // Chama a API Gemini com fallback automático
    $res_rep = chamarGeminiAPI($api_key, $prompt_completo, [
        'temperature'     => 0.75,
        'topP'            => 0.92,
        'topK'            => 40,
        'maxOutputTokens' => 8192,
    ], 45);

    if (!$res_rep['ok']) {
        http_response_code($res_rep['http']);
        echo json_encode(['erro' => $res_rep['erro']]);
        exit;
    }

    $texto_rep = $res_rep['texto'];

    // Limpa markdown, corrige quebras literais e faz parse do JSON
    $rep_dados = decodificarJsonIA($texto_rep);

    if (!is_array($rep_dados) || empty($rep_dados['sugestoes'][0]['dados'])) {
        // Tenta montar estrutura mínima a partir do texto bruto
        echo json_encode([
            'sugestoes' => [[
                'texto'      => 'Reportagem gerada (formato inesperado)',
                'explicacao' => 'A IA retornou texto mas não no formato esperado. Texto bruto retornado.',
                'dados' => [
                    'chapeu'     => '',
                    'titulo'     => '',
                    'subtitulo'  => '',
                    'keywords'   => '',
                    'corpo_html' => '<p>' . htmlspecialchars($texto_rep, ENT_QUOTES, 'UTF-8') . '</p>',
                    'corpo'      => $texto_rep,
                ]
            ]]
        ]);
        exit;
    }

    // Sanitiza saída antes de retornar
    $s = $rep_dados['sugestoes'][0];
    $d = $s['dados'];
    echo json_encode([
        'sugestoes' => [[
            'texto'      => trim((string)($s['texto']      ?? 'Reportagem gerada')),
            'explicacao' => trim((string)($s['explicacao'] ?? '')),
            'dados' => [
                'chapeu'     => mb_strtoupper(trim((string)($d['chapeu']     ?? ''))),
                'titulo'     => trim((string)($d['titulo']     ?? '')),
                'subtitulo'  => trim((string)($d['subtitulo']  ?? '')),
                'keywords'   => trim((string)($d['keywords']   ?? '')),
                'corpo_html' => trim((string)($d['corpo_html'] ?? '')),
                'corpo'      => trim((string)($d['corpo']      ?? '')),
            ],
        ]]
    ]);
    exit;
}
// ============================================================
// FIM DO MODO REPORTAGEM COMPLETA
// ============================================================

// ============================================================
// MODO ESPECIAL: GERAR ENQUETE COMPLETA
// ============================================================
if ($tipo_conteudo === 'enquete_completa') {
    $qtd_opcoes    = max(2, min(6, (int)($input['qtd_opcoes'] ?? 4)));
    $categoria_tag = trim((string)($input['categoria_tag'] ?? 'Geral'));

    $prompt_enquete = <<<PROMPT
Você é um Assistente Editorial especializado em jornalismo escolar brasileiro. Sua tarefa é criar uma enquete escolar atrativa, clara e imparcial para a seção "Voz do Aluno".

CONTEXTO DO JORNAL:
Jornal: {$nome_jornal}
Público-alvo: {$publico_alvo}
Categoria temática da enquete: {$categoria_tag}

ASSUNTO / TEMA DA ENQUETE:
{$assunto}

INFORMAÇÕES ADICIONAIS:
{$informacoes}

PARÂMETROS:
- Estilo: {$rotulo_estilo}
- Quantidade exata de opções de resposta: {$qtd_opcoes}

REGRAS EDITORIAIS OBRIGATÓRIAS:
1. Escreva em português brasileiro correto, natural e adequado ao público escolar.
2. A pergunta deve ser direta, clara, imparcial (sem induzir a uma resposta específica) e gerar engajamento.
3. A descrição (contexto breve) deve ter 1 a 2 frases explicando o objetivo da votação sem inventar fatos ou datas não informados.
4. Gere exatamente {$qtd_opcoes} opções de resposta curtas, distintas, equilibradas e mutuamente exclusivas.

ESTRUTURA OBRIGATÓRIA DE SAÍDA (JSON puro, sem markdown):
{
  "sugestoes": [
    {
      "texto": "Resumo da enquete gerada",
      "explicacao": "Breve nota editorial sobre a formulação da pergunta e opções",
      "dados": {
        "pergunta": "Pergunta clara e envolvente da enquete?",
        "descricao": "Contexto breve explicando o propósito da votação.",
        "categoria_tag": "{$categoria_tag}",
        "opcoes": [
          "Opção 1",
          "Opção 2"
        ]
      }
    }
  ]
}
PROMPT;

    $res_enq = chamarGeminiAPI($api_key, $prompt_enquete, [
        'temperature'     => 0.8,
        'topP'            => 0.92,
        'topK'            => 40,
        'maxOutputTokens' => 2048,
    ], 30);

    if (!$res_enq['ok']) {
        http_response_code($res_enq['http']);
        echo json_encode(['erro' => $res_enq['erro']]);
        exit;
    }

    $texto_enq = $res_enq['texto'];
    $enq_dados = decodificarJsonIA($texto_enq);

    if (!is_array($enq_dados) || empty($enq_dados['sugestoes'][0]['dados']['pergunta'])) {
        echo json_encode(['erro' => 'A IA não retornou uma estrutura de enquete válida. Tente novamente com mais detalhes.']);
        exit;
    }

    $s = $enq_dados['sugestoes'][0];
    $d = $s['dados'];
    $opcoes_limpas = array_values(array_filter(array_map(fn($o) => trim((string)$o), (array)($d['opcoes'] ?? []))));

    echo json_encode([
        'sugestoes' => [[
            'texto'      => trim((string)($s['texto']      ?? 'Enquete gerada')),
            'explicacao' => trim((string)($s['explicacao'] ?? '')),
            'dados' => [
                'pergunta'      => trim((string)($d['pergunta']      ?? '')),
                'descricao'     => trim((string)($d['descricao']     ?? '')),
                'categoria_tag' => trim((string)($d['categoria_tag'] ?? $categoria_tag)),
                'opcoes'        => $opcoes_limpas,
            ],
        ]]
    ]);
    exit;
}
// ============================================================
// FIM DO MODO ENQUETE COMPLETA
// ============================================================

// ---- Instruções específicas por tipo ----
$instrucoes_tipo = match($tipo_conteudo) {
    'titulo'           => 'O título deve ser curto (até 8 palavras), impactante, identitário do jornal e memorável.',
    'subtitulo'        => 'O subtítulo deve complementar o título com até 15 palavras, contextualizando a proposta editorial.',
    'descricao'        => 'A descrição deve ter 2 a 4 frases, apresentando a edição de forma atrativa e informativa.',
    'manchete'         => 'A manchete deve ser a chamada principal da edição: direta, factual, de alto impacto. Máximo 12 palavras.',
    'chamada'          => 'A chamada de capa deve ser uma frase curta (até 10 palavras) que desperte curiosidade e interesse.',
    'keywords'         => 'Gere de 5 a 8 palavras-chave separadas por vírgulas, relevantes para buscadores e redes sociais.',
    'resumo'           => 'O resumo editorial deve sintetizar os principais temas da edição em 3 a 5 frases claras.',
    'apresentacao'     => 'O texto de apresentação deve ter tom editorial, 2 a 3 parágrafos, apresentando o jornal ao leitor.',
    'meta_desc'        => 'A meta description deve ter entre 120 e 155 caracteres, ser atrativa para buscadores e conter as palavras-chave principais.',
    'chapeu'           => 'O chapéu é uma etiqueta curta (1 a 3 palavras) exibida em CAIXA ALTA acima do título. Ex: PREMIAÇÃO, ENTREVISTA EXCLUSIVA.',
    'citacao'          => 'A citação em destaque deve ser uma frase marcante, de impacto, com até 25 palavras. Deve parecer uma fala real de alguém relacionada ao tema.',
    'titulo_noticia'   => 'O título da reportagem deve ser direto, factual e atrativo. Máximo 10 palavras. Não invente fatos.',
    'subtitulo_noticia' => 'O subtítulo deve complementar o título com 1 a 2 frases curtas, expandindo o contexto sem repetir informações.',
    'enquete_pergunta'  => 'A pergunta da enquete deve ser clara, direta, imparcial e envolvente para estudantes (máximo 15 palavras).',
    'enquete_descricao' => 'A descrição da enquete deve explicar em 1 a 2 frases breves o propósito da votação para os estudantes.',
    'checagem_fontes'   => 'Liste somente afirmações que exigem confirmação externa, números, datas, nomes, citações ou atribuição de fonte. Para cada item, diga o que verificar e qual fonte seria adequada. Não afirme que algo é verdadeiro; trate tudo como pendência de apuração.',
    'acessibilidade_midia' => 'Crie até três descrições alternativas objetivas para a mídia a partir exclusivamente do contexto textual fornecido. Declare na explicação que a descrição deve ser conferida com a imagem ou vídeo real antes de publicar. Não invente elementos visuais.',
    'roteiro_entrevista' => 'Crie um roteiro de perguntas abertas, éticas e não indutivas para a fonte indicada no contexto. Inclua perguntas de contexto, evidência, impacto e confirmação de dados. Não invente fatos.',
    default            => 'Gere um texto adequado ao tipo de conteúdo solicitado.',
};

if ($tipo_conteudo === 'revisao_editorial') {
    $prompt = <<<PROMPT
Você é um Editor-Chefe experiente de jornalismo escolar brasileiro.

CONTEXTO DO JORNAL:
{$contexto_jornal}

TAREFA: Faça uma revisão editorial construtiva do texto abaixo (título + corpo) sem reescrever a matéria inteira.
Aponte de 3 a 5 observações objetivas sobre: clareza do lide, coesão, possíveis lacunas de informação (quem/quando/onde), tom jornalístico e pontuação/ortografia.

TEXTO PARA REVISÃO:
{$texto_existente}

FORMATO DE RESPOSTA (JSON puro, sem markdown, sem ```json):
{
  "pontos": [
    "Ponto 1 objetivo e construtivo",
    "Ponto 2 objetivo e construtivo"
  ]
}
PROMPT;
    $res = chamarGemini($prompt, $api_key, 0.35);
    if (!$res['sucesso']) {
        http_response_code(502);
        echo json_encode(['sucesso' => false, 'erro' => $res['erro']]);
        exit;
    }
    $dados = extrairJsonGemini($res['texto']);
    if (!$dados || empty($dados['pontos']) || !is_array($dados['pontos'])) {
        echo json_encode(['sucesso' => false, 'erro' => 'Não foi possível gerar a revisão editorial.']);
        exit;
    }
    echo json_encode(['sucesso' => true, 'pontos' => array_slice(array_map('strval', $dados['pontos']), 0, 5)], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($tipo_conteudo === 'seo_completo') {
    $prompt = <<<PROMPT
Você é um especialista em SEO para jornalismo escolar brasileiro.

TAREFA: Com base no título e no conteúdo abaixo, gere uma meta description (entre 130 e 155 caracteres) e de 5 a 7 palavras-chave separadas por vírgula.

CONTEÚDO:
{$assunto}
{$informacoes}

FORMATO DE RESPOSTA (JSON puro, sem markdown, sem ```json):
{
  "meta_description": "Resumo atrativo para buscadores...",
  "keywords": "palavra1, palavra2, palavra3, palavra4, palavra5"
}
PROMPT;
    $res = chamarGemini($prompt, $api_key, 0.3);
    if (!$res['sucesso']) {
        http_response_code(502);
        echo json_encode(['sucesso' => false, 'erro' => $res['erro']]);
        exit;
    }
    $dados = extrairJsonGemini($res['texto']);
    if (!$dados || empty($dados['meta_description'])) {
        echo json_encode(['sucesso' => false, 'erro' => 'Não foi possível gerar os dados de SEO.']);
        exit;
    }
    echo json_encode([
        'sucesso' => true,
        'meta_description' => (string)$dados['meta_description'],
        'keywords' => (string)($dados['keywords'] ?? ''),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ---- Monta o prompt ----
if ($modo === 'gerar') {
    $prompt = <<<PROMPT
Você é um Assistente Editorial especializado em jornalismo escolar brasileiro.

CONTEXTO DO JORNAL:
{$contexto_jornal}

TAREFA: Gerar sugestões de "{$rotulo_tipo}" com estilo "{$rotulo_estilo}".

ASSUNTO / CONTEXTO FORNECIDO:
{$assunto}

INFORMAÇÕES ADICIONAIS:
{$informacoes}

INSTRUÇÕES ESPECÍFICAS PARA ESTE TIPO DE CONTEÚDO:
{$instrucoes_tipo}

REGRAS EDITORIAIS OBRIGATÓRIAS:
- Escreva em português brasileiro culto, fluido e contemporâneo, adequado ao jornalismo escolar de referência.
- Use voz ativa, verbos precisos e estrutura clara (pirâmide invertida quando aplicável).
- NÃO invente fatos, números, datas, nomes, cargos ou declarações que não estejam no contexto fornecido.
- NÃO use clichês vazios ("nos dias de hoje", "vale ressaltar", "é importante destacar") nem títulos sensacionalistas.
- Diferencie claramente informação factual de opinião ou análise.
- Se o contexto fornecido for insuficiente para evitar suposições, sinalize isso objetivamente na explicação.

FORMATO DE RESPOSTA (JSON puro, sem markdown, sem ```json):
{
  "sugestoes": [
    {
      "texto": "Texto da sugestão 1",
      "explicacao": "Breve explicação da proposta (1-2 frases)"
    },
    {
      "texto": "Texto da sugestão 2",
      "explicacao": "Breve explicação da proposta (1-2 frases)"
    },
    {
      "texto": "Texto da sugestão 3",
      "explicacao": "Breve explicação da proposta (1-2 frases)"
    }
  ]
}
PROMPT;
} else {
    // Modo aprimoramento
    $acao_aprimoramento = trim($input['acao_aprimoramento'] ?? 'melhorar');
    $acoes_desc = [
        'melhorar'       => 'Melhore o texto tornando-o mais profissional, claro e impactante',
        'gramatica'      => 'Corrija erros gramaticais e ortográficos, mantendo o sentido original',
        'profissional'   => 'Reescreva com linguagem mais profissional e jornalística',
        'atrativo'       => 'Torne o texto mais atrativo e envolvente para o leitor',
        'encurtar'       => 'Encurte o texto mantendo as informações essenciais',
        'objetivo'       => 'Crie uma versão mais objetiva e direta',
        'alternativas'   => 'Crie alternativas diferentes mantendo o sentido original',
        'descricao'      => 'Melhore a descrição sem alterar o sentido original',
    ];
    $acao_desc = $acoes_desc[$acao_aprimoramento] ?? 'Melhore o texto';

    $prompt = <<<PROMPT
Você é um Assistente Editorial especializado em jornalismo escolar brasileiro.

CONTEXTO DO JORNAL:
{$contexto_jornal}

TEXTO ORIGINAL (tipo: {$rotulo_tipo}):
{$texto_existente}

TAREFA: {$acao_desc}. Estilo desejado: "{$rotulo_estilo}".

REGRAS EDITORIAIS OBRIGATÓRIAS:
- Escreva exclusivamente em português brasileiro correto.
- Não invente fatos ou informações que não estejam no texto original.
- Não altere o sentido das informações originais.
- Melhore apenas a forma, não o conteúdo factual.

FORMATO DE RESPOSTA (JSON puro, sem markdown, sem ```json):
{
  "sugestoes": [
    {
      "texto": "Versão aprimorada 1",
      "explicacao": "O que foi melhorado nesta versão (1-2 frases)"
    },
    {
      "texto": "Versão aprimorada 2",
      "explicacao": "O que foi melhorado nesta versão (1-2 frases)"
    },
    {
      "texto": "Versão aprimorada 3",
      "explicacao": "O que foi melhorado nesta versão (1-2 frases)"
    }
  ]
}
PROMPT;
}

// ---- Chama a API Gemini com fallback automático ----
$res_padrao = chamarGeminiAPI($api_key, $prompt, [
    'temperature'     => 0.85,
    'topP'            => 0.95,
    'topK'            => 40,
    'maxOutputTokens' => 2048,
], 30);

if (!$res_padrao['ok']) {
    http_response_code($res_padrao['http']);
    echo json_encode(['erro' => $res_padrao['erro']]);
    exit;
}

$texto_gerado = $res_padrao['texto'];

$dados = decodificarJsonIA($texto_gerado);

if (!is_array($dados) || empty($dados['sugestoes'])) {
    // Retorna o texto bruto como sugestão única
    echo json_encode([
        'sugestoes' => [
            ['texto' => $texto_gerado, 'explicacao' => 'Sugestão gerada pela IA.']
        ]
    ]);
    exit;
}

// Sanitiza as sugestões antes de retornar
$sugestoes_limpas = [];
foreach ($dados['sugestoes'] as $s) {
    if (!is_array($s) || empty($s['texto'])) continue;
    $sugestoes_limpas[] = [
        'texto'      => trim((string)($s['texto']      ?? '')),
        'explicacao' => trim((string)($s['explicacao'] ?? '')),
    ];
}

if (empty($sugestoes_limpas)) {
    echo json_encode(['erro' => 'Nenhuma sugestão válida foi gerada. Tente novamente com mais contexto.']);
    exit;
}

// Log de uso (opcional, não bloqueia)
try {
    $pdo_log = getDBConnection();
    if ($pdo_log) {
        $uid = $_SESSION['usuario_id'] ?? null;
        $st_log = $pdo_log->prepare(
            "INSERT INTO ai_usage_log (usuario_id, tipo_conteudo, modo, criado_em) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE criado_em = NOW()"
        );
        $st_log->execute([$uid, $tipo_conteudo, $modo]);
    }
} catch (Exception $e) {
    // Silencioso
}

echo json_encode([
    'sugestoes' => $sugestoes_limpas,
    'tipo'      => $tipo_conteudo,
    'modo'      => $modo,
]);
exit;
