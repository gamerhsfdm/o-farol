<?php
/**
 * O FAROL - Mudança de status de matérias com permissões, checklist e auditoria.
 * Usado pelo Kanban, pelas ações em lote e por qualquer fluxo que mova uma matéria de etapa.
 */
declare(strict_types=1);

const FAROL_STATUS_NOTICIA = ['rascunho', 'revisao', 'aprovado', 'agendado', 'publicado', 'arquivado'];

function farol_rotulo_status(string $s): string
{
    return match ($s) {
        'rascunho'  => 'Rascunho',
        'revisao'   => 'Em revisão',
        'aprovado'  => 'Aprovada',
        'agendado'  => 'Agendada',
        'publicado' => 'Publicada',
        'arquivado' => 'Arquivada',
        default     => ucfirst($s),
    };
}

/**
 * Move uma matéria para outro status.
 *
 * @return array{ok:bool,erro?:string,bloqueios?:array<int,string>,pode_forcar?:bool,status?:string,sem_mudanca?:bool,acao?:string}
 */
function farol_mudar_status(PDO $pdo, int $id, string $novo, bool $forcar = false): array
{
    if (!in_array($novo, FAROL_STATUS_NOTICIA, true)) {
        return ['ok' => false, 'erro' => 'Status inválido.'];
    }
    $n = farol_checklist_dados($pdo, $id);
    if (!$n) {
        return ['ok' => false, 'erro' => 'Matéria não encontrada.'];
    }
    if (!can_edit_noticia($n)) {
        return ['ok' => false, 'erro' => 'Você não tem permissão para alterar esta matéria.'];
    }
    if (!can_set_status($novo)) {
        return ['ok' => false, 'erro' => 'Seu papel não permite colocar matérias no status "' . farol_rotulo_status($novo) . '".'];
    }
    $atual = (string)$n['status'];
    if ($atual === $novo) {
        return ['ok' => true, 'status' => $novo, 'sem_mudanca' => true];
    }
    if ($novo === 'agendado' && empty($n['agendado_para'])) {
        return ['ok' => false, 'erro' => 'Para agendar, defina a data e a hora na tela de Agendamento.', 'acao' => 'agendamento'];
    }

    $av = farol_avaliar_transicao($n, $atual, $novo, $forcar);
    if (!$av['permitido']) {
        return [
            'ok' => false,
            'erro' => 'Pendências obrigatórias: ' . implode('; ', $av['bloqueios']) . '.',
            'bloqueios' => $av['bloqueios'],
            'pode_forcar' => $av['pode_forcar'],
        ];
    }

    $limpar_agenda = in_array($novo, ['rascunho', 'revisao', 'arquivado'], true);
    $sql = "UPDATE noticias SET status = ?, "
        . "publicado_em = CASE WHEN ? = 'publicado' AND publicado_em IS NULL THEN NOW() ELSE publicado_em END, "
        . ($limpar_agenda ? "agendado_para = NULL, " : "")
        . "atualizado_em = NOW() WHERE id = ?";
    $pdo->prepare($sql)->execute([$novo, $novo, $id]);

    $detalhe = 'Status: ' . farol_rotulo_status($atual) . ' → ' . farol_rotulo_status($novo);
    if ($av['ignorado']) {
        $detalhe .= ' (checklist ignorado: ' . implode('; ', $av['bloqueios']) . ')';
    }
    log_audit('mudar_status', 'noticias', $id, $detalhe);

    return ['ok' => true, 'status' => $novo];
}

/**
 * Publica as matérias agendadas cuja data já passou e registra o "batimento" do cron
 * (usado pelo painel de saúde do sistema). Retorna os títulos publicados.
 *
 * @return array<int, string>
 */
function farol_publicar_agendadas(PDO $pdo, bool $registrar_batimento = true): array
{
    $publicadas = [];
    $st = $pdo->query("SELECT id, titulo FROM noticias WHERE status = 'agendado' AND agendado_para IS NOT NULL AND agendado_para <= NOW() LIMIT 50");
    $upd = $pdo->prepare("UPDATE noticias SET status = 'publicado', publicado_em = COALESCE(agendado_para, NOW()), atualizado_em = NOW() WHERE id = ? AND status = 'agendado'");
    foreach ($st->fetchAll() as $n) {
        $upd->execute([(int)$n['id']]);
        if ($upd->rowCount() === 1) {
            $publicadas[] = "#{$n['id']} '{$n['titulo']}'";
            log_audit('publicacao_agendada', 'noticias', (int)$n['id'], 'Publicação agendada disparada automaticamente');
        }
    }
    if ($registrar_batimento) {
        farol_config_salvar($pdo, 'cron_ultima_execucao', date('Y-m-d H:i:s'));
    }
    return $publicadas;
}
