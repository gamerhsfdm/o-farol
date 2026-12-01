<?php
/**
 * O FAROL - Jogos escolares: placares e resultados exibidos na capa.
 */
declare(strict_types=1);
$admin_title = "Jogos escolares";
$admin_breadcrumb = "Jogos escolares";
require_once __DIR__ . '/header.php';

farol_crud([
    'tabela' => 'jogos_resultados', 'arquivo' => 'jogos.php', 'modulo' => 'Jogos escolares', 'icone' => 'trophy',
    'titulo' => 'Jogos escolares', 'singular' => 'jogo',
    'subtitulo' => 'Cadastre os placares da semana. A capa do portal mostra os 4 primeiros jogos visíveis, na ordem definida.',
    'ajuda_topo' => 'Dica: use o campo <strong>Ordem</strong> (menor número aparece primeiro) para decidir quais partidas aparecem na capa.',
    'perm_editar' => 'conteudo.gerir',
    'ordem_sql' => 't.ordem ASC, t.id DESC',
    'busca' => ['equipe_a', 'equipe_b', 'modalidade', 'fase'],
    'ativo_col' => 'destaque_home',
    'titulo_registro' => static fn(array $r): string => ($r['equipe_a'] ?? '') . ' x ' . ($r['equipe_b'] ?? ''),
    'campos' => [
        ['nome' => 'modalidade', 'rotulo' => 'Modalidade', 'tipo' => 'text', 'obrigatorio' => true, 'max' => 80, 'padrao' => 'Futsal Masculino'],
        ['nome' => 'fase', 'rotulo' => 'Fase / rodada', 'tipo' => 'text', 'max' => 80, 'placeholder' => 'Ex.: Semifinal, Rodada 3'],
        ['nome' => 'equipe_a', 'rotulo' => 'Equipe A', 'tipo' => 'text', 'obrigatorio' => true, 'max' => 100, 'placeholder' => 'Informática 3º A'],
        ['nome' => 'placar_a', 'rotulo' => 'Placar da equipe A', 'tipo' => 'number', 'min' => 0, 'padrao' => 0],
        ['nome' => 'equipe_b', 'rotulo' => 'Equipe B', 'tipo' => 'text', 'obrigatorio' => true, 'max' => 100, 'placeholder' => 'Redes 2º B'],
        ['nome' => 'placar_b', 'rotulo' => 'Placar da equipe B', 'tipo' => 'number', 'min' => 0, 'padrao' => 0],
        ['nome' => 'data_jogo', 'rotulo' => 'Data do jogo', 'tipo' => 'date'],
        ['nome' => 'ordem', 'rotulo' => 'Ordem na capa', 'tipo' => 'number', 'min' => 0, 'padrao' => 0, 'ajuda' => 'Menor número aparece primeiro.'],
        ['nome' => 'destaque_home', 'rotulo' => 'Exibir na capa', 'tipo' => 'checkbox', 'padrao' => 1, 'texto' => 'Mostrar este jogo na página inicial'],
    ],
    'colunas' => [
        ['rotulo' => 'Partida', 'render' => static fn(array $r): string => '<div class="cell__title">' . e($r['equipe_a']) . ' <strong>' . (int)$r['placar_a'] . ' × ' . (int)$r['placar_b'] . '</strong> ' . e($r['equipe_b']) . '</div>'],
        ['rotulo' => 'Modalidade', 'render' => static fn(array $r): string => e($r['modalidade']) . (!empty($r['fase']) ? '<div class="cell__meta">' . e($r['fase']) . '</div>' : '')],
        ['rotulo' => 'Data', 'classe' => 't-nowrap', 'render' => static fn(array $r): string => !empty($r['data_jogo']) ? e(date('d/m/Y', strtotime((string)$r['data_jogo']))) : '<span class="muted">—</span>'],
        ['rotulo' => 'Ordem', 'render' => static fn(array $r): string => (string)(int)$r['ordem']],
    ],
]);

require_once __DIR__ . '/footer.php';
