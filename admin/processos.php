<?php
/**
 * O FAROL - Processos seletivos: editais, prazos e calendário acadêmico.
 */
declare(strict_types=1);
$admin_title = "Processos seletivos";
$admin_breadcrumb = "Processos seletivos";
require_once __DIR__ . '/header.php';

farol_crud([
    'tabela' => 'processos_seletivos', 'arquivo' => 'processos.php', 'modulo' => 'Processos seletivos', 'icone' => 'calendar',
    'titulo' => 'Processos seletivos', 'singular' => 'processo',
    'subtitulo' => 'Editais, vestibulares e prazos. A capa do portal mostra os 3 primeiros visíveis, na ordem definida.',
    'ajuda_topo' => 'Atenção aos prazos: revise as datas limite com frequência e oculte os processos encerrados.',
    'perm_editar' => 'conteudo.gerir',
    'ordem_sql' => 't.ordem ASC, t.id DESC',
    'busca' => ['titulo', 'categoria', 'descricao', 'ano_referencia'],
    'ativo_col' => 'ativo',
    'titulo_registro' => static fn(array $r): string => (string)($r['titulo'] ?? ''),
    'campos' => [
        ['nome' => 'categoria', 'rotulo' => 'Categoria', 'tipo' => 'text', 'obrigatorio' => true, 'max' => 80, 'placeholder' => 'SENAC 2026, Faculdade Sesc…'],
        ['nome' => 'ano_referencia', 'rotulo' => 'Ano de referência', 'tipo' => 'text', 'max' => 20, 'padrao' => '2026/2027'],
        ['nome' => 'titulo', 'rotulo' => 'Título', 'tipo' => 'text', 'obrigatorio' => true, 'max' => 150, 'largura' => 'full'],
        ['nome' => 'descricao', 'rotulo' => 'Descrição', 'tipo' => 'textarea', 'obrigatorio' => true, 'linhas' => 3, 'max' => 1500],
        ['nome' => 'link_edital', 'rotulo' => 'Link do edital', 'tipo' => 'url', 'max' => 255, 'placeholder' => 'https://…'],
        ['nome' => 'data_limite', 'rotulo' => 'Data limite (texto livre)', 'tipo' => 'text', 'max' => 80, 'placeholder' => '30 de novembro'],
        ['nome' => 'ordem', 'rotulo' => 'Ordem na capa', 'tipo' => 'number', 'min' => 0, 'padrao' => 0],
        ['nome' => 'ativo', 'rotulo' => 'Visibilidade', 'tipo' => 'checkbox', 'padrao' => 1, 'texto' => 'Exibir no portal'],
    ],
    'colunas' => [
        ['rotulo' => 'Processo', 'render' => static fn(array $r): string => '<div class="cell__title">' . e($r['titulo']) . '</div><div class="cell__meta">' . e($r['categoria']) . ' · ' . e($r['ano_referencia']) . '</div>'],
        ['rotulo' => 'Prazo', 'classe' => 't-nowrap', 'render' => static fn(array $r): string => !empty($r['data_limite']) ? e($r['data_limite']) : '<span class="muted">—</span>'],
        ['rotulo' => 'Edital', 'render' => static fn(array $r): string => !empty($r['link_edital']) ? '<a href="' . e($r['link_edital']) . '" target="_blank" rel="noopener">Abrir</a>' : '<span class="muted">—</span>'],
        ['rotulo' => 'Ordem', 'render' => static fn(array $r): string => (string)(int)$r['ordem']],
    ],
]);

require_once __DIR__ . '/footer.php';
