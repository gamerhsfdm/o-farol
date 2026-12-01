<?php
/**
 * O FAROL - Rótulos legíveis para as ações registradas em logs_auditoria.
 */
declare(strict_types=1);

function farol_rotulo_acao(string $acao): string
{
    static $mapa = [
        'login' => 'Login', 'logout' => 'Logout', 'login_falha' => 'Falha de login', 'login_bloqueio' => 'Conta bloqueada por tentativas',
        'registro_conta' => 'Cadastro solicitado', 'aprovar_cadastro' => 'Cadastro aprovado', 'recusar_cadastro' => 'Cadastro recusado',
        'criar_usuario' => 'Usuário criado', 'editar_usuario' => 'Usuário editado', 'excluir_usuario' => 'Usuário excluído', 'status_usuario' => 'Usuário ativado/desativado',
        'alterar_senha' => 'Senha alterada', 'editar_perfil' => 'Perfil editado',
        'criar_noticia' => 'Matéria criada', 'editar_noticia' => 'Matéria editada', 'excluir_noticia' => 'Matéria excluída', 'duplicar_noticia' => 'Matéria duplicada',
        'mudar_status' => 'Status da matéria alterado', 'checklist_ignorado' => 'Checklist ignorado', 'agendar_noticia' => 'Publicação agendada',
        'cancelar_agendamento' => 'Agendamento cancelado', 'publicacao_agendada' => 'Publicação automática',
        'upload_media' => 'Upload de mídia', 'atualizar_config' => 'Configurações alteradas', 'adicionar_nota_editorial' => 'Nota editorial adicionada',
        'pauta_em_analise' => 'Pauta em análise', 'pauta_recusada' => 'Pauta recusada', 'pauta_reabrir' => 'Pauta reaberta', 'pauta_aprovada' => 'Pauta aprovada',
        'pauta_atribuicao' => 'Pauta atribuída/atualizada', 'pauta_para_materia' => 'Pauta virou matéria', 'pauta_publica' => 'Pauta enviada pelo portal',
        'moderar_comentario' => 'Comentário moderado', 'excluir_comentario' => 'Comentário excluído', 'comentario_publico' => 'Comentário enviado pelo portal',
        'backup_gerado' => 'Backup gerado', 'backup_baixado' => 'Backup baixado', 'backup_excluido' => 'Backup excluído', 'auditoria_exportada' => 'Auditoria exportada',
<<<<<<< HEAD
        'conteudo_salvar' => 'Conteúdo do portal salvo', 'conteudo_excluir' => 'Conteúdo do portal excluído',
        'correcao_publicada' => 'Correção/atualização publicada', 'correcao_removida' => 'Correção/atualização removida',
        'home_ordem' => 'Ordem da página inicial alterada', 'media_otimizada' => 'Imagem otimizada (WebP)', 'media_excluida' => 'Imagem excluída',
        'edicao_montada' => 'Edição montada',
=======
>>>>>>> aaabe057671568eecc531b089d24084a58b15884
        'toggle_autor' => 'Autor ativado/desativado', 'excluir_enquete' => 'Enquete excluída',
    ];
    return $mapa[$acao] ?? ucfirst(str_replace('_', ' ', $acao));
}

/** Tom do selo de uma ação: bad (risco), warn (atenção), ok (positiva), neutral. */
function farol_tom_acao(string $acao): string
{
    if (in_array($acao, ['login_falha', 'login_bloqueio'], true) || str_starts_with($acao, 'excluir_') || $acao === 'recusar_cadastro' || $acao === 'backup_excluido') {
        return 'bad';
    }
    if (in_array($acao, ['checklist_ignorado', 'alterar_senha', 'atualizar_config', 'status_usuario', 'editar_usuario', 'backup_baixado', 'auditoria_exportada'], true)) {
        return 'warn';
    }
    if (in_array($acao, ['login', 'logout'], true)) {
        return 'neutral';
    }
    return 'ok';
}
