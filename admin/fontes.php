<?php
/**
 * O FAROL - Banco de fontes e entrevistados
 * Cadastro reaproveitável de pessoas e instituições consultadas, com histórico de uso nas matérias.
 */
declare(strict_types=1);
$admin_title = "Banco de fontes";
$admin_breadcrumb = "Banco de fontes";
require_once __DIR__ . '/header.php';

farol_crud([
    'tabela' => 'fontes', 'arquivo' => 'fontes.php', 'modulo' => 'Banco de fontes', 'icone' => 'contact',
    'titulo' => 'Banco de fontes', 'singular' => 'fonte',
    'subtitulo' => 'Quem já foi entrevistado ou consultado, com contato e histórico. Vincule as fontes dentro do editor de cada matéria.',
    'ajuda_topo' => '<strong>Cuidado com dados pessoais (LGPD):</strong> registre só o necessário, use contatos institucionais sempre que possível e, para menores de 18 anos, guarde a autorização do responsável. Contatos e edição de fontes cadastradas por outras pessoas ficam restritos à equipe de edição.',
    'perm_editar' => null,
    'perm_excluir' => 'fontes.excluir',
    'criado_por_col' => 'criado_por',
    // Quem não é da edição só altera as fontes que cadastrou (protege contatos de terceiros)
    'pode_editar_linha' => static fn(array $r): bool => can('noticias.ver_todas') || (int)($r['criado_por'] ?? 0) === user_id(),
    'ordem_sql' => 't.nome ASC',
    'busca' => ['nome', 'funcao', 'instituicao', 'area', 'observacoes'],
    'ativo_col' => 'ativo',
    'select_extra' => ", (SELECT COUNT(*) FROM noticia_fontes nf WHERE nf.fonte_id = t.id) AS usos, (SELECT MAX(nf2.entrevistado_em) FROM noticia_fontes nf2 WHERE nf2.fonte_id = t.id) AS ultimo_uso",
    'titulo_registro' => static fn(array $r): string => (string)($r['nome'] ?? ''),
    'campos' => [
        ['nome' => 'nome', 'rotulo' => 'Nome', 'tipo' => 'text', 'obrigatorio' => true, 'max' => 150, 'largura' => 'full'],
        ['nome' => 'funcao', 'rotulo' => 'Função / cargo', 'tipo' => 'text', 'max' => 150, 'placeholder' => 'Professora de Biologia'],
        ['nome' => 'instituicao', 'rotulo' => 'Instituição', 'tipo' => 'text', 'max' => 150],
        ['nome' => 'area', 'rotulo' => 'Área / tema', 'tipo' => 'text', 'max' => 120, 'placeholder' => 'Ciência, esporte, saúde…', 'ajuda' => 'Ajuda a encontrar a fonte certa depois.'],
        ['nome' => 'telefone', 'rotulo' => 'Telefone', 'tipo' => 'text', 'max' => 40],
        ['nome' => 'email', 'rotulo' => 'E-mail', 'tipo' => 'email'],
        ['nome' => 'menor_de_idade', 'rotulo' => 'Menor de idade', 'tipo' => 'checkbox', 'texto' => 'Tem menos de 18 anos (exige autorização do responsável)'],
        ['nome' => 'observacoes', 'rotulo' => 'Observações', 'tipo' => 'textarea', 'linhas' => 3, 'max' => 2000, 'placeholder' => 'Melhor horário, autorização arquivada, restrições…'],
        ['nome' => 'ativo', 'rotulo' => 'Situação', 'tipo' => 'checkbox', 'padrao' => 1, 'texto' => 'Fonte ativa (aparece na seleção do editor)'],
    ],
    'colunas' => [
        ['rotulo' => 'Fonte', 'render' => static fn(array $r): string => '<div class="cell__title">' . e($r['nome']) . (!empty($r['menor_de_idade']) ? ' ' . ui_badge('Menor de idade', 'warn') : '') . '</div>'
            . '<div class="cell__meta">' . e(trim(($r['funcao'] ?? '') . (!empty($r['funcao']) && !empty($r['instituicao']) ? ' · ' : '') . ($r['instituicao'] ?? ''))) . '</div>'],
        ['rotulo' => 'Área', 'render' => static fn(array $r): string => !empty($r['area']) ? e($r['area']) : '<span class="muted">—</span>'],
        ['rotulo' => 'Contato', 'render' => static function (array $r): string {
            $pode = can('noticias.ver_todas') || (int)($r['criado_por'] ?? 0) === user_id();
            if (!$pode) {
                return '<span class="muted" title="Visível para a equipe de edição e para quem cadastrou">restrito</span>';
            }
            $partes = array_filter([$r['telefone'] ?? '', $r['email'] ?? '']);
            return $partes ? e(implode(' · ', $partes)) : '<span class="muted">—</span>';
        }],
        ['rotulo' => 'Uso', 'classe' => 't-nowrap', 'render' => static fn(array $r): string => (int)$r['usos'] > 0
            ? (int)$r['usos'] . ' matéria' . ((int)$r['usos'] === 1 ? '' : 's') . (!empty($r['ultimo_uso']) ? '<div class="cell__meta">última: ' . e(date('d/m/Y', strtotime((string)$r['ultimo_uso']))) . '</div>' : '')
            : '<span class="muted">nunca usada</span>'],
    ],
]);

require_once __DIR__ . '/footer.php';
