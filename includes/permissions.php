<?php
/**
 * O FAROL - Matriz de permissões por papel
 *
 * Papéis: admin > editor_chefe > editor > colaborador.
 * O admin passa sempre. Colaboradores só enxergam/editam as próprias matérias
 * (criado_por) e apenas enquanto estiverem em rascunho ou revisão.
 */
declare(strict_types=1);

const FAROL_PAPEIS = ['admin', 'editor_chefe', 'editor', 'colaborador'];

/**
 * Permissão => papéis autorizados (admin é implícito).
 */
function farol_permissoes(): array
{
    $editor_mais = ['admin', 'editor_chefe', 'editor'];
    $chefia      = ['admin', 'editor_chefe'];

    return [
        'noticias.ver_todas'    => $editor_mais,
        'noticias.editar_todas' => $editor_mais,
        'noticias.publicar'     => $editor_mais,
        'noticias.arquivar'     => $editor_mais,
        'noticias.aprovar'      => $chefia,
        'noticias.excluir'      => $chefia,
        'checklist.ignorar'     => $chefia,
        'categorias.gerir'      => $chefia,
        'autores.gerir'         => $editor_mais,
        'media.excluir'         => $editor_mais,
        'homepage.gerir'        => $chefia,
        'enquetes.gerir'        => $editor_mais,
        'pautas.gerir'          => $editor_mais,
<<<<<<< HEAD
        'conteudo.gerir'        => $editor_mais,
        'fontes.excluir'        => $editor_mais,
        'correcoes.publicar'    => $editor_mais,
=======
>>>>>>> aaabe057671568eecc531b089d24084a58b15884
        'comentarios.moderar'   => $editor_mais,
        'edicoes.gerir'         => $editor_mais,
        'agendamento.gerir'     => $editor_mais,
        'analytics.ver'         => $editor_mais,
        'usuarios.gerir'        => $chefia,
        'auditoria.ver'         => $chefia,
        'config.gerir'          => ['admin'],
        'backup.gerir'          => ['admin'],
    ];
}

/**
 * Permissão exigida para abrir cada página do painel (páginas ausentes: qualquer usuário logado).
 */
function farol_permissao_da_pagina(string $arquivo): ?string
{
    static $mapa = [
        'categorias.php'  => 'categorias.gerir',
        'autores.php'     => 'autores.gerir',
        'homepage.php'    => 'homepage.gerir',
        'enquetes.php'    => 'enquetes.gerir',
        'comentarios.php' => 'comentarios.moderar',
        'edicoes.php'     => 'edicoes.gerir',
        'agendamento.php' => 'agendamento.gerir',
        'users.php'       => 'usuarios.gerir',
        'settings.php'    => 'config.gerir',
        'analytics.php'   => 'analytics.ver',
        'auditoria.php'   => 'auditoria.ver',
        'backup.php'      => 'backup.gerir',
<<<<<<< HEAD
        'jogos.php'       => 'conteudo.gerir',
        'clube-livro.php' => 'conteudo.gerir',
        'processos.php'   => 'conteudo.gerir',
        'flagrantes.php'  => 'conteudo.gerir',
        'edicao-montar.php' => 'edicoes.gerir',
        'edicao-impressao.php' => 'edicoes.gerir',
=======
>>>>>>> aaabe057671568eecc531b089d24084a58b15884
    ];
    return $mapa[$arquivo] ?? null;
}

function user_id(): int
{
    return (int)($_SESSION['usuario_id'] ?? 0);
}

function user_role(): string
{
    $p = (string)($_SESSION['usuario_papel'] ?? 'colaborador');
    return in_array($p, FAROL_PAPEIS, true) ? $p : 'colaborador';
}

function can(string $permissao, ?string $papel = null): bool
{
    $papel = $papel ?? user_role();
    if ($papel === 'admin') {
        return true;
    }
    $mapa = farol_permissoes();
    return isset($mapa[$permissao]) && in_array($papel, $mapa[$permissao], true);
}

/**
 * Encerra a requisição com a página (ou JSON) de acesso negado.
 */
function negar_acesso(bool $json = false, string $mensagem = 'Você não tem permissão para acessar este recurso.'): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(403);
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['sucesso' => false, 'ok' => false, 'erro' => $mensagem], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $voltar = defined('BASE_URL') ? BASE_URL . '/admin/dashboard.php' : '/';
    echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<meta name="robots" content="noindex, nofollow"><title>Acesso negado — O FAROL</title>'
        . '<style>body{font-family:system-ui,sans-serif;background:#f5f4f0;color:#1d1c19;display:grid;place-items:center;min-height:100vh;margin:0}'
        . '.b{max-width:420px;padding:32px;background:#fff;border:1px solid #e6e5e0;border-radius:12px;text-align:center}'
        . 'h1{font-size:20px;margin:0 0 8px}p{color:#6e6c65;font-size:14px;line-height:1.5;margin:0 0 20px}'
        . 'a{display:inline-block;background:#1d1c19;color:#fff;text-decoration:none;padding:9px 16px;border-radius:8px;font-size:13px;font-weight:600}</style></head>'
        . '<body><div class="b"><h1>Acesso negado</h1><p>' . htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<a href="' . htmlspecialchars($voltar, ENT_QUOTES, 'UTF-8') . '">Voltar ao painel</a></div></body></html>';
    exit;
}

function require_perm(string $permissao, bool $json = false): void
{
    if (!can($permissao)) {
        negar_acesso($json);
    }
}

/** Colaborador só vê as próprias matérias; os demais papéis veem todas. */
function can_view_noticia(array $n): bool
{
    if (can('noticias.ver_todas')) {
        return true;
    }
    return (int)($n['criado_por'] ?? 0) === user_id() && user_id() > 0;
}

/** Colaborador só edita as próprias matérias enquanto estiverem em rascunho ou revisão. */
function can_edit_noticia(array $n): bool
{
    if (can('noticias.editar_todas')) {
        return true;
    }
    return (int)($n['criado_por'] ?? 0) === user_id()
        && user_id() > 0
        && in_array((string)($n['status'] ?? 'rascunho'), ['rascunho', 'revisao'], true);
}

/** O papel atual pode colocar uma matéria neste status? */
function can_set_status(string $novo): bool
{
    return match ($novo) {
        'rascunho', 'revisao' => true,
        'aprovado'            => can('noticias.aprovar'),
        'agendado', 'publicado' => can('noticias.publicar'),
        'arquivado'           => can('noticias.arquivar'),
        default               => false,
    };
}
