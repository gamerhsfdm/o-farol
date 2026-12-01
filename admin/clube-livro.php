<?php
/**
 * O FAROL - Clube do Livro: obra do mês, próxima leitura e inscrições.
 */
declare(strict_types=1);
$admin_title = "Clube do Livro";
$admin_breadcrumb = "Clube do Livro";
require_once __DIR__ . '/header.php';

farol_crud([
    'tabela' => 'clube_livro', 'arquivo' => 'clube-livro.php', 'modulo' => 'Clube do Livro', 'icone' => 'book',
    'titulo' => 'Clube do Livro', 'singular' => 'livro',
    'subtitulo' => 'Obra do mês, resenha curta e próxima leitura. A capa do portal mostra o registro visível mais recente.',
    'perm_editar' => 'conteudo.gerir',
    'ordem_sql' => 't.id DESC',
    'busca' => ['titulo_livro', 'autor_livro', 'chamada_editorial'],
    'ativo_col' => 'ativo',
    'titulo_registro' => static fn(array $r): string => (string)($r['titulo_livro'] ?? ''),
    'campos' => [
        ['nome' => 'titulo_livro', 'rotulo' => 'Título da obra', 'tipo' => 'text', 'obrigatorio' => true, 'max' => 150],
        ['nome' => 'autor_livro', 'rotulo' => 'Autor(a)', 'tipo' => 'text', 'obrigatorio' => true, 'max' => 120],
        ['nome' => 'chamada_editorial', 'rotulo' => 'Chamada editorial', 'tipo' => 'text', 'obrigatorio' => true, 'max' => 255, 'largura' => 'full', 'placeholder' => 'Uma frase que resuma o debate do mês'],
        ['nome' => 'resumo', 'rotulo' => 'Resumo', 'tipo' => 'textarea', 'obrigatorio' => true, 'linhas' => 4, 'max' => 3000],
        ['nome' => 'capa_url', 'rotulo' => 'Capa do livro', 'tipo' => 'image', 'alt_padrao' => 'Capa do livro'],
        ['nome' => 'proxima_leitura_titulo', 'rotulo' => 'Próxima leitura (título)', 'tipo' => 'text', 'max' => 150],
        ['nome' => 'proxima_leitura_autor', 'rotulo' => 'Próxima leitura (autor)', 'tipo' => 'text', 'max' => 120],
        ['nome' => 'info_inscricao', 'rotulo' => 'Informações de inscrição', 'tipo' => 'text', 'max' => 255, 'largura' => 'full', 'placeholder' => 'Inscrições abertas no balcão da biblioteca.'],
        ['nome' => 'ativo', 'rotulo' => 'Visibilidade', 'tipo' => 'checkbox', 'padrao' => 1, 'texto' => 'Exibir no portal'],
    ],
    'colunas' => [
        ['rotulo' => 'Capa', 'render' => static fn(array $r): string => !empty($r['capa_url'])
            ? '<img src="' . e(BASE_URL . '/' . farol_midia_norm((string)$r['capa_url'])) . '" alt="" style="width:40px;height:56px;object-fit:cover;border-radius:4px;border:1px solid var(--line)">'
            : '<span class="muted">—</span>'],
        ['rotulo' => 'Obra', 'render' => static fn(array $r): string => '<div class="cell__title">' . e($r['titulo_livro']) . '</div><div class="cell__meta">' . e($r['autor_livro']) . '</div>'],
        ['rotulo' => 'Próxima leitura', 'render' => static fn(array $r): string => !empty($r['proxima_leitura_titulo']) ? e($r['proxima_leitura_titulo']) : '<span class="muted">—</span>'],
    ],
]);

require_once __DIR__ . '/footer.php';
