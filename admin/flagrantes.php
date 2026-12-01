<?php
/**
 * O FAROL - Flagrantes da semana: foto em destaque na capa.
 */
declare(strict_types=1);
$admin_title = "Flagrantes da semana";
$admin_breadcrumb = "Flagrantes da semana";
require_once __DIR__ . '/header.php';

farol_crud([
    'tabela' => 'flagrantes_semana', 'arquivo' => 'flagrantes.php', 'modulo' => 'Flagrantes da semana', 'icone' => 'image',
    'titulo' => 'Flagrantes da semana', 'singular' => 'flagrante',
    'subtitulo' => 'A foto da semana na capa. O flagrante visível mais recente é o que aparece no portal.',
    'ajuda_topo' => 'Sempre informe o <strong>fotógrafo</strong> (crédito) e escreva uma <strong>legenda descritiva</strong>, que também ajuda leitores com leitor de tela.',
    'perm_editar' => 'conteudo.gerir',
    'ordem_sql' => 't.id DESC',
    'busca' => ['titulo', 'legenda', 'fotografo', 'campus_local'],
    'ativo_col' => 'destaque',
    'titulo_registro' => static fn(array $r): string => (string)($r['titulo'] ?? ''),
    'campos' => [
        ['nome' => 'titulo', 'rotulo' => 'Título', 'tipo' => 'text', 'obrigatorio' => true, 'max' => 150, 'largura' => 'full'],
        ['nome' => 'legenda', 'rotulo' => 'Legenda', 'tipo' => 'textarea', 'obrigatorio' => true, 'linhas' => 3, 'max' => 1000],
        ['nome' => 'foto_url', 'rotulo' => 'Foto', 'tipo' => 'image', 'obrigatorio' => true, 'alt_padrao' => 'Flagrante da semana'],
        ['nome' => 'fotografo', 'rotulo' => 'Fotógrafo(a)', 'tipo' => 'text', 'max' => 120],
        ['nome' => 'campus_local', 'rotulo' => 'Local', 'tipo' => 'text', 'max' => 100, 'placeholder' => 'Campus em foco'],
        ['nome' => 'destaque', 'rotulo' => 'Visibilidade', 'tipo' => 'checkbox', 'padrao' => 1, 'texto' => 'Exibir na capa'],
    ],
    'colunas' => [
        ['rotulo' => 'Foto', 'render' => static fn(array $r): string => !empty($r['foto_url'])
            ? '<img src="' . e(BASE_URL . '/' . farol_midia_norm((string)$r['foto_url'])) . '" alt="" style="width:72px;height:48px;object-fit:cover;border-radius:6px;border:1px solid var(--line)">'
            : '<span class="muted">—</span>'],
        ['rotulo' => 'Flagrante', 'render' => static fn(array $r): string => '<div class="cell__title">' . e($r['titulo']) . '</div><div class="cell__meta truncate-1">' . e((string)$r['legenda']) . '</div>'],
        ['rotulo' => 'Crédito', 'render' => static fn(array $r): string => !empty($r['fotografo']) ? e($r['fotografo']) . (!empty($r['campus_local']) ? '<div class="cell__meta">' . e($r['campus_local']) . '</div>' : '') : '<span class="muted">sem crédito</span>'],
        ['rotulo' => 'Publicado', 'classe' => 't-nowrap', 'render' => static fn(array $r): string => e(ui_date($r['criado_em'] ?? null, false))],
    ],
]);

require_once __DIR__ . '/footer.php';
