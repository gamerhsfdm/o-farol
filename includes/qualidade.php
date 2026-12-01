<?php
/**
 * O FAROL - Qualidade editorial: acessibilidade do texto, revisão por regras do jornal,
 * métricas de leitura e similaridade com matérias já existentes (originalidade interna).
 */
declare(strict_types=1);

/** Converte o HTML do editor em texto puro, preservando quebras entre blocos. */
function farol_texto_puro(string $html): string
{
    $t = preg_replace('#</(p|div|h[1-6]|li|blockquote|tr)>#i', "\n", $html) ?? $html;
    $t = preg_replace('#<br\s*/?>#i', "\n", $t) ?? $t;
    $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = str_replace("\xc2\xa0", ' ', $t);
    return trim($t);
}

/**
 * Verificações de acessibilidade do conteúdo (HTML do editor).
 *
 * @return array{imagens:int,imagens_sem_alt:int,titulos_ok:bool,links_ruins:int,problemas:array<int,string>}
 */
function farol_acessibilidade(string $html): array
{
    $problemas = [];

    // Imagens sem texto alternativo
    $total_img = 0;
    $sem_alt = 0;
    if (preg_match_all('/<img\b[^>]*>/i', $html, $m)) {
        foreach ($m[0] as $tag) {
            $total_img++;
            if (!preg_match('/\balt\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $tag, $a) || trim((string)($a[2] ?? '') . (string)($a[3] ?? '')) === '') {
                $sem_alt++;
            }
        }
    }
    if ($sem_alt > 0) {
        $problemas[] = $sem_alt . ' imagem(ns) no texto sem descrição (alt).';
    }

    // Hierarquia de títulos: sem <h1> no corpo e sem saltos (h2 → h4)
    $titulos_ok = true;
    if (preg_match_all('/<h([1-6])\b/i', $html, $h)) {
        $niveis = array_map('intval', $h[1]);
        if (in_array(1, $niveis, true)) {
            $titulos_ok = false;
            $problemas[] = 'Há título de nível 1 no corpo do texto; o título da matéria já é o nível 1. Use h2 ou h3.';
        }
        $anterior = 1;
        foreach ($niveis as $n) {
            if ($n > $anterior + 1) {
                $titulos_ok = false;
                $problemas[] = "Salto na hierarquia de títulos (h{$anterior} → h{$n}).";
                break;
            }
            $anterior = $n;
        }
    }

    // Links sem texto claro
    $links_ruins = 0;
    if (preg_match_all('#<a\b[^>]*>(.*?)</a>#is', $html, $l)) {
        foreach ($l[1] as $interno) {
            $txt = mb_strtolower(trim(strip_tags($interno)), 'UTF-8');
            $tem_img_com_alt = (bool)preg_match('/<img\b[^>]*\balt\s*=\s*"[^"]+"/i', $interno);
            if (($txt === '' && !$tem_img_com_alt) || in_array($txt, ['clique aqui', 'aqui', 'saiba mais', 'leia mais', 'link', 'veja mais', 'acesse', 'clique'], true)) {
                $links_ruins++;
            }
        }
    }
    if ($links_ruins > 0) {
        $problemas[] = $links_ruins . ' link(s) com texto vago ("clique aqui", "saiba mais") ou vazio. Descreva o destino no próprio texto do link.';
    }

    // Tabelas sem cabeçalho
    if (preg_match('/<table\b/i', $html) && !preg_match('/<th\b/i', $html)) {
        $problemas[] = 'Há tabela sem células de cabeçalho (th).';
    }

    return ['imagens' => $total_img, 'imagens_sem_alt' => $sem_alt, 'titulos_ok' => $titulos_ok, 'links_ruins' => $links_ruins, 'problemas' => $problemas];
}

/** Lê o glossário do manual de redação: linhas "evitar => preferir". */
function farol_glossario_redacao(): array
{
    $g = [];
    foreach (preg_split('/\R/u', farol_config('glossario_redacao', '')) ?: [] as $linha) {
        if (preg_match('/^\s*(.+?)\s*(?:=>|->|→)\s*(.+?)\s*$/u', $linha, $m)) {
            $g[mb_strtolower(trim($m[1]), 'UTF-8')] = trim($m[2]);
        }
    }
    return $g;
}

/** Estimativa de sílabas em português (grupos vocálicos). */
function farol_silabas(string $palavra): int
{
    preg_match_all('/[aeiouáàâãéêíóôõúü]+/iu', $palavra, $m);
    return max(1, count($m[0]));
}

/**
 * Revisão por regras de estilo, pontuação e do glossário do jornal.
 *
 * @return array{problemas:array<int,array<string,string>>,metricas:array<string,mixed>}
 */
function farol_revisar_regras(string $html): array
{
    $texto = farol_texto_puro($html);
    $p = [];
    $add = static function (string $tipo, string $trecho, string $sugestao, string $motivo) use (&$p): void {
        if (count($p) < 80) {
            $p[] = ['tipo' => $tipo, 'trecho' => mb_substr($trecho, 0, 120), 'sugestao' => $sugestao, 'motivo' => $motivo];
        }
    };

    if (preg_match_all('/\b(\p{L}{2,})\s+\1\b/iu', $texto, $m)) {
        foreach ($m[0] as $t) { $add('ortografia', $t, preg_replace('/\b(\p{L}+)\s+\1\b/iu', '$1', $t) ?? $t, 'Palavra repetida em sequência.'); }
    }
    if (preg_match_all('/\S[ \t]{2,}\S/u', $texto, $m)) {
        foreach (array_slice($m[0], 0, 5) as $t) { $add('ortografia', $t, preg_replace('/[ \t]{2,}/u', ' ', $t) ?? $t, 'Espaço duplo.'); }
    }
    if (preg_match_all('/\p{L}\s+[,.;:!?]/u', $texto, $m)) {
        foreach (array_slice($m[0], 0, 6) as $t) { $add('ortografia', $t, preg_replace('/\s+([,.;:!?])/u', '$1', $t) ?? $t, 'Espaço antes da pontuação.'); }
    }
    if (preg_match_all('/\p{L}[,;]\p{L}/u', $texto, $m)) {
        foreach (array_slice($m[0], 0, 6) as $t) { $add('ortografia', $t, preg_replace('/([,;])/u', '$1 ', $t) ?? $t, 'Falta espaço após a vírgula/ponto e vírgula.'); }
    }
    if (preg_match_all('/[!?]{2,}|\.{4,}/u', $texto, $m)) {
        foreach (array_slice($m[0], 0, 4) as $t) { $add('estilo', $t, mb_substr($t, 0, 1), 'Evite pontuação repetida em texto jornalístico.'); }
    }
    if (preg_match_all('/\b\p{Lu}{4,}\b(?:\s+\p{Lu}{4,}\b)+/u', $texto, $m)) {
        foreach (array_slice($m[0], 0, 4) as $t) { $add('estilo', $t, mb_convert_case(mb_strtolower($t, 'UTF-8'), MB_CASE_TITLE, 'UTF-8'), 'Trecho em caixa alta: use destaque com moderação.'); }
    }
    if (preg_match_all('/\b(vou|vai|vamos|vão|iremos)\s+estar\s+\p{L}+ndo\b/iu', $texto, $m)) {
        foreach ($m[0] as $t) { $add('estilo', $t, 'use o verbo direto (ex.: "vou fazer")', 'Gerundismo.'); }
    }

    // Expressões frequentemente problemáticas
    $expressoes = [
        'a nível de' => 'em nível de / no âmbito de', 'através de' => 'por meio de / mediante', 'haja visto' => 'haja vista',
        'ao invés de' => 'em vez de (use "ao invés de" só para oposição)', 'mais melhor' => 'melhor', 'mais pior' => 'pior',
        'a medida que' => 'à medida que', 'por causa que' => 'porque', 'de encontro a' => 'confira: "ao encontro de" = a favor',
        'vc' => 'você', 'tbm' => 'também', 'pra' => 'para', 'né' => 'não é', 'tá' => 'está',
    ];
    foreach ($expressoes as $termo => $sug) {
        if (preg_match('/(?<![\p{L}])' . preg_quote($termo, '/') . '(?![\p{L}])/iu', $texto, $m)) {
            $add('clareza', $m[0], $sug, 'Expressão a revisar no estilo jornalístico.');
        }
    }
    // Glossário próprio do jornal
    foreach (farol_glossario_redacao() as $evitar => $preferir) {
        if ($evitar !== '' && preg_match('/(?<![\p{L}])' . preg_quote($evitar, '/') . '(?![\p{L}])/iu', $texto, $m)) {
            $add('glossario', $m[0], $preferir, 'Manual de redação do jornal.');
        }
    }

    // Frases e parágrafos longos
    $frases = preg_split('/(?<=[.!?])\s+/u', preg_replace('/\s+/u', ' ', $texto) ?? $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $palavras_total = 0;
    $silabas_total = 0;
    foreach ($frases as $f) {
        $ps = preg_split('/\s+/u', trim($f), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $n = count($ps);
        $palavras_total += $n;
        foreach ($ps as $w) { $silabas_total += farol_silabas(preg_replace('/[^\p{L}]/u', '', $w) ?? $w); }
        if ($n > 40) {
            $add('clareza', mb_substr($f, 0, 90) . '…', 'divida em duas ou mais frases', "Frase longa ({$n} palavras). O ideal em jornalismo é até ~25.");
        }
    }
    $paragrafos = preg_split('/\n+/u', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    foreach ($paragrafos as $par) {
        $n = count(preg_split('/\s+/u', trim($par), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        if ($n > 150) {
            $add('clareza', mb_substr($par, 0, 90) . '…', 'quebre em parágrafos menores', "Parágrafo longo ({$n} palavras).");
        }
    }

    $nf = max(1, count($frases));
    $np = max(1, $palavras_total);
    $flesch = 248.835 - 1.015 * ($np / $nf) - 84.6 * ($silabas_total / $np);
    $nivel = $flesch >= 75 ? 'Muito fácil' : ($flesch >= 50 ? 'Fácil a médio' : ($flesch >= 25 ? 'Difícil' : 'Muito difícil'));

    return [
        'problemas' => $p,
        'metricas' => [
            'palavras' => $palavras_total, 'frases' => count($frases), 'paragrafos' => count($paragrafos),
            'media_palavras_frase' => round($np / $nf, 1), 'flesch' => (int)round($flesch), 'nivel' => $nivel,
        ],
    ];
}

/** Conjunto de "shingles" (janelas de k palavras, em hash) de um texto. */
function farol_shingles(string $texto, int $k = 5): array
{
    $ps = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($texto, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $set = [];
    for ($i = 0, $n = count($ps) - $k + 1; $i < $n; $i++) {
        $set[crc32(implode(' ', array_slice($ps, $i, $k)))] = true;
    }
    return $set;
}

/**
 * Similaridade com as demais matérias do próprio jornal (reaproveitamento de trechos).
 *
 * @return array{max:int,curto:bool,matches:array<int,array{id:int,titulo:string,pct:int,status:string}>}
 */
function farol_similaridade(PDO $pdo, string $html, int $ignorar_id = 0, int $limite = 400): array
{
    $meu = farol_shingles(farol_texto_puro($html));
    if (count($meu) < 15) {
        return ['max' => 0, 'curto' => true, 'matches' => []];
    }
    $st = $pdo->prepare("SELECT id, titulo, conteudo, status FROM noticias WHERE id <> ? ORDER BY id DESC LIMIT " . (int)$limite);
    $st->execute([$ignorar_id]);
    $achados = [];
    foreach ($st->fetchAll() as $o) {
        $outro = farol_shingles(farol_texto_puro((string)$o['conteudo']));
        if (!$outro) {
            continue;
        }
        $comum = count(array_intersect_key($meu, $outro));
        $pct = (int)round($comum / count($meu) * 100);
        if ($pct >= 12) {
            $achados[] = ['id' => (int)$o['id'], 'titulo' => (string)$o['titulo'], 'pct' => $pct, 'status' => (string)$o['status']];
        }
    }
    usort($achados, static fn($a, $b) => $b['pct'] <=> $a['pct']);
    return ['max' => $achados ? $achados[0]['pct'] : 0, 'curto' => false, 'matches' => array_slice($achados, 0, 5)];
}

/** Sincroniza as fontes vinculadas à matéria (mantém a data de entrevista das que já estavam). */
function farol_sincronizar_fontes(PDO $pdo, int $noticia_id, array $ids): void
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    try {
        if ($ids) {
            $marcas = implode(',', array_fill(0, count($ids), '?'));
            $pdo->prepare("DELETE FROM noticia_fontes WHERE noticia_id = ? AND fonte_id NOT IN ({$marcas})")->execute(array_merge([$noticia_id], $ids));
            $ins = $pdo->prepare("INSERT IGNORE INTO noticia_fontes (noticia_id, fonte_id, entrevistado_em) SELECT ?, id, CURDATE() FROM fontes WHERE id = ?");
            foreach ($ids as $fid) {
                $ins->execute([$noticia_id, $fid]);
            }
        } else {
            $pdo->prepare("DELETE FROM noticia_fontes WHERE noticia_id = ?")->execute([$noticia_id]);
        }
    } catch (Throwable $e) {
        error_log('[O Farol] Falha ao sincronizar fontes: ' . $e->getMessage());
    }
}

/** Chaves aceitas na checagem de fatos do editor. */
const FAROL_CHECAGEM_CHAVES = ['fontes', 'citacoes', 'ortografia', 'direitos', 'creditos'];

/** Valida o JSON da checagem de fatos: só chaves conhecidas, valores verdadeiro/falso. */
function farol_checagem_normalizar(string $json): string
{
    $d = json_decode($json, true);
    $limpo = [];
    foreach (FAROL_CHECAGEM_CHAVES as $k) {
        $limpo[$k] = is_array($d) && !empty($d[$k]);
    }
    return json_encode($limpo, JSON_UNESCAPED_UNICODE) ?: '{}';
}