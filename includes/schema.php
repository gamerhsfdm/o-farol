<?php
/**
 * O FAROL - Atualização automática e idempotente da estrutura do banco.
 *
 * Aplicada uma única vez (controle pela chave configuracoes.schema_versao), na primeira
 * requisição ao painel/login após a atualização. O mesmo conteúdo existe em
 * database/migrations/2026-11-29_seguranca_analytics_kanban_pautas_auditoria.sql
 * para quem preferir executar manualmente no phpMyAdmin.
 */
declare(strict_types=1);

const FAROL_SCHEMA_VERSAO = 8;

function farol_coluna_existe(PDO $pdo, string $tabela, string $coluna): bool
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $st->execute([$tabela, $coluna]);
    return (int)$st->fetchColumn() > 0;
}

function farol_indice_existe(PDO $pdo, string $tabela, string $indice): bool
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?");
    $st->execute([$tabela, $indice]);
    return (int)$st->fetchColumn() > 0;
}

function farol_add_coluna(PDO $pdo, string $tabela, string $coluna, string $definicao): void
{
    if (!farol_coluna_existe($pdo, $tabela, $coluna)) {
        $pdo->exec("ALTER TABLE `{$tabela}` ADD COLUMN `{$coluna}` {$definicao}");
    }
}

function farol_add_indice(PDO $pdo, string $tabela, string $indice, string $colunas): void
{
    if (!farol_indice_existe($pdo, $tabela, $indice)) {
        $pdo->exec("ALTER TABLE `{$tabela}` ADD INDEX `{$indice}` ({$colunas})");
    }
}

/**
 * Garante que a estrutura esteja na versão atual. Seguro para chamar em toda requisição:
 * depois de aplicada, custa uma única consulta simples.
 */
function farol_garantir_schema(): void
{
    static $executado = false;
    if ($executado) {
        return;
    }
    $executado = true;

    $pdo = getDBConnection();
    if (!$pdo) {
        return;
    }

    try {
        $atual = (int)$pdo->query("SELECT valor FROM configuracoes WHERE chave = 'schema_versao'")->fetchColumn();
    } catch (Throwable $e) {
        return; // banco ainda não importado
    }
    if ($atual >= FAROL_SCHEMA_VERSAO) {
        return;
    }

    try {
        // --- Segurança: cadastro com aprovação e troca obrigatória de senha ---
        farol_add_coluna($pdo, 'usuarios', 'cadastro_pendente', 'TINYINT(1) NOT NULL DEFAULT 0');
        farol_add_coluna($pdo, 'usuarios', 'trocar_senha', 'TINYINT(1) NOT NULL DEFAULT 0');

        // Contas que ainda usam a senha padrão publicada no README precisam trocá-la.
        $st = $pdo->prepare("SELECT id, senha FROM usuarios WHERE email = ? LIMIT 1");
        $st->execute(['admin@ofarol.sescsenac.edu.br']);
        if ($adm = $st->fetch()) {
            if (password_verify('Admin@2026Farol', (string)$adm['senha'])) {
                $pdo->prepare("UPDATE usuarios SET trocar_senha = 1 WHERE id = ?")->execute([(int)$adm['id']]);
            }
        }

        // --- Analytics: visualizações únicas e buscas ---
        $pdo->exec("CREATE TABLE IF NOT EXISTS `visualizacoes_log` (
            `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
            `noticia_id` INT NOT NULL,
            `visitante` VARCHAR(64) NOT NULL,
            `dia` DATE NOT NULL,
            `origem` VARCHAR(30) NOT NULL DEFAULT 'direto',
            `dispositivo` VARCHAR(12) NOT NULL DEFAULT 'desktop',
            `visto_em` DATETIME NOT NULL,
            UNIQUE KEY `uq_view_unica` (`noticia_id`, `visitante`, `dia`),
            KEY `idx_view_dia` (`dia`),
            KEY `idx_view_noticia_dia` (`noticia_id`, `dia`),
            CONSTRAINT `fk_view_noticia` FOREIGN KEY (`noticia_id`) REFERENCES `noticias`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `buscas_log` (
            `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
            `termo` VARCHAR(120) NOT NULL,
            `resultados` INT NOT NULL DEFAULT 0,
            `visitante` VARCHAR(64) NULL,
            `criado_em` DATETIME NOT NULL,
            KEY `idx_busca_termo` (`termo`),
            KEY `idx_busca_criado` (`criado_em`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // --- Mini-CRM de pautas ---
        farol_add_coluna($pdo, 'pautas_sugestoes', 'responsavel_id', 'INT NULL');
        farol_add_coluna($pdo, 'pautas_sugestoes', 'prazo', 'DATE NULL');
        farol_add_coluna($pdo, 'pautas_sugestoes', 'prioridade', "ENUM('baixa','normal','alta') NOT NULL DEFAULT 'normal'");
        farol_add_coluna($pdo, 'pautas_sugestoes', 'noticia_id', 'INT NULL');
        farol_add_coluna($pdo, 'pautas_sugestoes', 'atualizado_em', 'TIMESTAMP NULL DEFAULT NULL');
        farol_add_indice($pdo, 'pautas_sugestoes', 'idx_pauta_responsavel', '`responsavel_id`, `prazo`');
        farol_add_indice($pdo, 'pautas_sugestoes', 'idx_pauta_noticia', '`noticia_id`');

        // --- Auditoria: índices para filtros rápidos ---
        farol_add_indice($pdo, 'logs_auditoria', 'idx_log_criado', '`criado_em`');
        farol_add_indice($pdo, 'logs_auditoria', 'idx_log_acao', '`acao`, `criado_em`');
        farol_add_indice($pdo, 'logs_auditoria', 'idx_log_ip', '`ip`, `acao`, `criado_em`');

        // --- v3: banco de fontes, correções públicas e ordem na edição ---
        $pdo->exec("CREATE TABLE IF NOT EXISTS `fontes` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `nome` VARCHAR(150) NOT NULL,
            `funcao` VARCHAR(150) NULL,
            `instituicao` VARCHAR(150) NULL,
            `area` VARCHAR(120) NULL,
            `telefone` VARCHAR(40) NULL,
            `email` VARCHAR(150) NULL,
            `menor_de_idade` TINYINT(1) NOT NULL DEFAULT 0,
            `observacoes` TEXT NULL,
            `ativo` TINYINT(1) NOT NULL DEFAULT 1,
            `criado_por` INT NULL,
            `criado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY `idx_fonte_nome` (`nome`),
            KEY `idx_fonte_area` (`area`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `noticia_fontes` (
            `noticia_id` INT NOT NULL,
            `fonte_id` INT NOT NULL,
            `entrevistado_em` DATE NULL,
            PRIMARY KEY (`noticia_id`, `fonte_id`),
            KEY `idx_nf_fonte` (`fonte_id`),
            CONSTRAINT `fk_nf_noticia` FOREIGN KEY (`noticia_id`) REFERENCES `noticias`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_nf_fonte` FOREIGN KEY (`fonte_id`) REFERENCES `fontes`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `noticia_correcoes` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `noticia_id` INT NOT NULL,
            `tipo` ENUM('correcao','atualizacao') NOT NULL DEFAULT 'correcao',
            `texto` TEXT NOT NULL,
            `criado_por` INT NULL,
            `criado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY `idx_corr_noticia` (`noticia_id`, `criado_em`),
            CONSTRAINT `fk_corr_noticia` FOREIGN KEY (`noticia_id`) REFERENCES `noticias`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        farol_add_coluna($pdo, 'noticias', 'ordem_edicao', 'INT NULL');

        // --- Editor: pedido de ajustes do orientador e checagem de fatos persistida ---
        farol_add_coluna($pdo, 'noticias', 'ajustes_solicitados', 'TINYINT(1) NOT NULL DEFAULT 0');
        farol_add_coluna($pdo, 'noticias', 'checagem_fatos', 'TEXT NULL');

        // --- v5: Redefinição segura de senha + invalidação de sessões ---
        farol_add_coluna($pdo, 'usuarios', 'senha_alterada_em', 'DATETIME NULL');
        $pdo->exec("CREATE TABLE IF NOT EXISTS `senha_resets` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `usuario_id` INT NOT NULL,
            `token_hash` CHAR(64) NULL UNIQUE,
            `canal` ENUM('email','admin') NOT NULL DEFAULT 'email',
            `expira_em` DATETIME NULL,
            `usado_em` DATETIME NULL,
            `atendido_por` INT NULL,
            `ip` VARCHAR(45) NULL,
            `criado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY `idx_sr_usuario_criado` (`usuario_id`, `criado_em`),
            KEY `idx_sr_expira` (`expira_em`),
            CONSTRAINT `fk_sr_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // --- v6: Ponto focal da imagem de capa ---
        farol_add_coluna($pdo, 'noticias', 'capa_foco', "VARCHAR(20) NOT NULL DEFAULT '50% 50%'");

        // --- v7: Auditoria de uso do assistente de IA ---
        $pdo->exec("CREATE TABLE IF NOT EXISTS `ai_usage_log` (
            `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
            `usuario_id` INT NULL,
            `tipo_conteudo` VARCHAR(80) NOT NULL,
            `modo` VARCHAR(80) NOT NULL,
            `criado_em` DATETIME NOT NULL,
            UNIQUE KEY `uq_ai_usage` (`usuario_id`, `tipo_conteudo`, `modo`),
            KEY `idx_ai_usage_criado` (`criado_em`),
            CONSTRAINT `fk_ai_usage_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios`(`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // --- v8: Biblioteca de mídia — busca por caminho (mapa de uso, detalhes e conversão para WebP) ---
        farol_add_indice($pdo, 'media_library', 'idx_media_caminho', '`caminho`(191)');

        farol_config_salvar($pdo, 'schema_versao', (string)FAROL_SCHEMA_VERSAO);
    } catch (Throwable $e) {
        error_log('[O Farol] Falha ao atualizar o schema: ' . $e->getMessage());
    }
}
