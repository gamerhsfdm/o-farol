<?php
/**
 * O FAROL - Checklist de publicação e regras de transição de status.
 *
 * Itens "obrigatorio" bloqueiam aprovar/agendar/publicar (a menos que a chefia ignore ou a
 * configuração checklist_bloqueia esteja desligada). Itens "recomendado" apenas avisam.
 * As mesmas regras são espelhadas em JavaScript no editor (painel "Checklist de publicação").
 */
declare(strict_types=1);

/** Palavras do texto, ignorando HTML. */
function farol_contar_palavras(string $html): int
{
    $texto = trim(strip_tags(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    if ($texto === '') {
        return 0;
    }
    $partes = preg_split('/\s+/u', $texto);
    return is_array($partes) ? count($partes) : 0;
}

/**
 * Avalia a matéria. $d: titulo, subtitulo, conteudo, categoria_id, imagem_capa, legenda_capa,
 * credito_foto, meta_description, meta_keywords, professor_orientador, autores_qtd, notas_abertas.
 *
 * @return array<int, array{chave:string,nivel:string,ok:bool,rotulo:string,dica:string}>
 */
function farol_checklist(array $d): array
{
    $titulo   = trim((string)($d['titulo'] ?? ''));
    $palavras = farol_contar_palavras((string)($d['conteudo'] ?? ''));
    $tem_capa = trim((string)($d['imagem_capa'] ?? '')) !== '';
    $meta     = mb_strlen(trim((string)($d['meta_description'] ?? '')));
    $notas    = (int)($d['notas_abertas'] ?? 0);

    return [
        ['chave' => 'titulo', 'nivel' => 'obrigatorio', 'ok' => mb_strlen($titulo) >= 10,
         'rotulo' => 'Título com pelo menos 10 caracteres', 'dica' => 'Escreva um título claro e informativo.'],
        ['chave' => 'conteudo', 'nivel' => 'obrigatorio', 'ok' => $palavras >= 50,
         'rotulo' => 'Texto com pelo menos 50 palavras', 'dica' => "O texto tem {$palavras} palavra(s)."],
        ['chave' => 'categoria', 'nivel' => 'obrigatorio', 'ok' => (int)($d['categoria_id'] ?? 0) > 0,
         'rotulo' => 'Categoria definida', 'dica' => 'Escolha a editoria da matéria.'],
        ['chave' => 'autores', 'nivel' => 'obrigatorio', 'ok' => (int)($d['autores_qtd'] ?? 0) >= 1,
         'rotulo' => 'Pelo menos um autor discente', 'dica' => 'Marque quem assina a reportagem.'],
        ['chave' => 'orientador', 'nivel' => 'obrigatorio', 'ok' => trim((string)($d['professor_orientador'] ?? '')) !== '',
         'rotulo' => 'Professor orientador informado', 'dica' => 'Informe quem orientou a produção.'],
        ['chave' => 'credito', 'nivel' => 'obrigatorio', 'ok' => !$tem_capa || trim((string)($d['credito_foto'] ?? '')) !== '',
         'rotulo' => 'Crédito da foto de capa', 'dica' => $tem_capa ? 'Toda foto publicada precisa de crédito.' : 'Sem capa: não se aplica.'],
        ['chave' => 'notas', 'nivel' => 'obrigatorio', 'ok' => $notas === 0,
         'rotulo' => 'Notas editoriais resolvidas', 'dica' => $notas === 0 ? 'Nenhuma nota em aberto.' : "{$notas} nota(s) em aberto."],
        ['chave' => 'capa', 'nivel' => 'recomendado', 'ok' => $tem_capa,
         'rotulo' => 'Imagem de capa', 'dica' => 'Matérias com imagem têm mais leitura.'],
        ['chave' => 'legenda', 'nivel' => 'recomendado', 'ok' => !$tem_capa || trim((string)($d['legenda_capa'] ?? '')) !== '',
         'rotulo' => 'Legenda / descrição da capa', 'dica' => 'Ajuda leitores com leitor de tela.'],
        ['chave' => 'subtitulo', 'nivel' => 'recomendado', 'ok' => trim((string)($d['subtitulo'] ?? '')) !== '',
         'rotulo' => 'Subtítulo (linha fina)', 'dica' => 'Resuma a matéria em uma frase.'],
        ['chave' => 'titulo_tamanho', 'nivel' => 'recomendado', 'ok' => mb_strlen($titulo) <= 110,
         'rotulo' => 'Título com até 110 caracteres', 'dica' => 'Títulos longos são cortados nos cards.'],
        ['chave' => 'meta', 'nivel' => 'recomendado', 'ok' => $meta >= 50 && $meta <= 180,
         'rotulo' => 'Descrição para buscas (50 a 180 caracteres)', 'dica' => "Hoje: {$meta} caractere(s)."],
        ['chave' => 'keywords', 'nivel' => 'recomendado', 'ok' => trim((string)($d['meta_keywords'] ?? '')) !== '',
         'rotulo' => 'Palavras-chave', 'dica' => 'Ajudam a busca interna do portal.'],
    ];
}

/**
 * @return array{ok:int,total:int,pct:int,bloqueios:array<int,string>,avisos:array<int,string>}
 */
function farol_checklist_resumo(array $itens): array
{
    $ok = 0;
    $bloqueios = [];
    $avisos = [];
    foreach ($itens as $i) {
        if ($i['ok']) {
            $ok++;
        } elseif ($i['nivel'] === 'obrigatorio') {
            $bloqueios[] = $i['rotulo'];
        } else {
            $avisos[] = $i['rotulo'];
        }
    }
    $total = count($itens);
    return ['ok' => $ok, 'total' => $total, 'pct' => $total > 0 ? (int)round($ok / $total * 100) : 0, 'bloqueios' => $bloqueios, 'avisos' => $avisos];
}

/** Carrega a matéria com os campos extras que o checklist precisa. */
function farol_checklist_dados(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare("SELECT n.*, (SELECT COUNT(*) FROM noticia_autores na WHERE na.noticia_id = n.id) AS autores_qtd FROM noticias n WHERE n.id = ? LIMIT 1");
    $st->execute([$id]);
    $n = $st->fetch();
    if (!$n) {
        return null;
    }
    $n['notas_abertas'] = 0;
    try {
        $sn = $pdo->prepare("SELECT COUNT(*) FROM noticia_notas WHERE noticia_id = ? AND status_resolvido = 0");
        $sn->execute([$id]);
        $n['notas_abertas'] = (int)$sn->fetchColumn();
    } catch (Throwable $e) {
        // tabela de notas ainda não criada
    }
    return $n;
}

function farol_checklist_bloqueia(): bool
{
    return farol_config('checklist_bloqueia', '1') !== '0';
}

/** Status que só podem ser atingidos com o checklist em dia. */
function farol_status_exige_checklist(string $status): bool
{
    return in_array($status, ['aprovado', 'agendado', 'publicado'], true);
}

/**
 * Decide se a matéria pode entrar no status $novo.
 *
 * @return array{permitido:bool,bloqueios:array<int,string>,ignorado:bool,pode_forcar:bool}
 */
function farol_avaliar_transicao(array $dados, string $atual, string $novo, bool $forcar = false): array
{
    $r = ['permitido' => true, 'bloqueios' => [], 'ignorado' => false, 'pode_forcar' => can('checklist.ignorar')];
    if ($atual === $novo || !farol_status_exige_checklist($novo)) {
        return $r;
    }
    $resumo = farol_checklist_resumo(farol_checklist($dados));
    if (!$resumo['bloqueios'] || !farol_checklist_bloqueia()) {
        return $r;
    }
    $r['bloqueios'] = $resumo['bloqueios'];
    if ($forcar && $r['pode_forcar']) {
        $r['ignorado'] = true;
        return $r;
    }
    $r['permitido'] = false;
    return $r;
}
