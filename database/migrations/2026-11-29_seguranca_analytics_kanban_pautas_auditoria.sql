-- ============================================================================
-- O FAROL — Migração v2 (2026-11-29)
-- Segurança (cadastro com aprovação, troca de senha), audiência (visualizações únicas),
-- mini-CRM de pautas e índices da auditoria.
--
-- IMPORTANTE: o painel aplica esta mesma atualização AUTOMATICAMENTE no primeiro acesso
-- (includes/schema.php). Use este arquivo apenas se preferir rodar manualmente no phpMyAdmin.
-- É idempotente: pode ser executado mais de uma vez.
-- ============================================================================

-- Helper: adiciona coluna somente se ainda não existir
-- ---- usuarios.cadastro_pendente
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE usuarios ADD COLUMN cadastro_pendente TINYINT(1) NOT NULL DEFAULT 0', 'DO 0')
  FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'cadastro_pendente');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ---- usuarios.trocar_senha
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE usuarios ADD COLUMN trocar_senha TINYINT(1) NOT NULL DEFAULT 0', 'DO 0')
  FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'trocar_senha');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Exige troca da senha padrão do administrador inicial (o painel confere se ela ainda é a original)
UPDATE usuarios SET trocar_senha = 1
 WHERE email = 'admin@ofarol.sescsenac.edu.br'
   AND senha = '$2y$10$DIe8rFqp/e1eaHNjjWCjVeQckSSkPU1phYx5K90D/O4ogNkOQ6.b2';

-- ---- pautas_sugestoes (mini-CRM)
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pautas_sugestoes ADD COLUMN responsavel_id INT NULL', 'DO 0')
  FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pautas_sugestoes' AND COLUMN_NAME = 'responsavel_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pautas_sugestoes ADD COLUMN prazo DATE NULL', 'DO 0')
  FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pautas_sugestoes' AND COLUMN_NAME = 'prazo');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pautas_sugestoes ADD COLUMN prioridade ENUM(''baixa'',''normal'',''alta'') NOT NULL DEFAULT ''normal''', 'DO 0')
  FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pautas_sugestoes' AND COLUMN_NAME = 'prioridade');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pautas_sugestoes ADD COLUMN noticia_id INT NULL', 'DO 0')
  FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pautas_sugestoes' AND COLUMN_NAME = 'noticia_id');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pautas_sugestoes ADD COLUMN atualizado_em TIMESTAMP NULL DEFAULT NULL', 'DO 0')
  FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pautas_sugestoes' AND COLUMN_NAME = 'atualizado_em');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ---- índices
SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pautas_sugestoes ADD INDEX idx_pauta_responsavel (responsavel_id, prazo)', 'DO 0')
  FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pautas_sugestoes' AND INDEX_NAME = 'idx_pauta_responsavel');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE pautas_sugestoes ADD INDEX idx_pauta_noticia (noticia_id)', 'DO 0')
  FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pautas_sugestoes' AND INDEX_NAME = 'idx_pauta_noticia');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE logs_auditoria ADD INDEX idx_log_criado (criado_em)', 'DO 0')
  FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'logs_auditoria' AND INDEX_NAME = 'idx_log_criado');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE logs_auditoria ADD INDEX idx_log_acao (acao, criado_em)', 'DO 0')
  FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'logs_auditoria' AND INDEX_NAME = 'idx_log_acao');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE logs_auditoria ADD INDEX idx_log_ip (ip, acao, criado_em)', 'DO 0')
  FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'logs_auditoria' AND INDEX_NAME = 'idx_log_ip');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ---- Audiência
CREATE TABLE IF NOT EXISTS `visualizacoes_log` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `buscas_log` (
  `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
  `termo` VARCHAR(120) NOT NULL,
  `resultados` INT NOT NULL DEFAULT 0,
  `visitante` VARCHAR(64) NULL,
  `criado_em` DATETIME NOT NULL,
  KEY `idx_busca_termo` (`termo`),
  KEY `idx_busca_criado` (`criado_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---- Configurações novas
INSERT INTO configuracoes (chave, valor, grupo) VALUES
  ('registro_modo', 'aprovacao', 'acesso'),
  ('codigo_convite', '', 'acesso'),
  ('checklist_bloqueia', '1', 'editorial'),
  ('backup_manter', '10', 'sistema')
ON DUPLICATE KEY UPDATE chave = chave;

<<<<<<< HEAD
-- ---- v3: banco de fontes, correções públicas, ordem na edição (conteúdo e qualidade editorial)
CREATE TABLE IF NOT EXISTS `fontes` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `noticia_fontes` (
  `noticia_id` INT NOT NULL,
  `fonte_id` INT NOT NULL,
  `entrevistado_em` DATE NULL,
  PRIMARY KEY (`noticia_id`, `fonte_id`),
  KEY `idx_nf_fonte` (`fonte_id`),
  CONSTRAINT `fk_nf_noticia` FOREIGN KEY (`noticia_id`) REFERENCES `noticias`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_nf_fonte` FOREIGN KEY (`fonte_id`) REFERENCES `fontes`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `noticia_correcoes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `noticia_id` INT NOT NULL,
  `tipo` ENUM('correcao','atualizacao') NOT NULL DEFAULT 'correcao',
  `texto` TEXT NOT NULL,
  `criado_por` INT NULL,
  `criado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_corr_noticia` (`noticia_id`, `criado_em`),
  CONSTRAINT `fk_corr_noticia` FOREIGN KEY (`noticia_id`) REFERENCES `noticias`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @s = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE noticias ADD COLUMN ordem_edicao INT NULL', 'DO 0')
  FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'noticias' AND COLUMN_NAME = 'ordem_edicao');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

INSERT INTO configuracoes (chave, valor, grupo) VALUES
  ('manual_redacao', '', 'editorial'),
  ('glossario_redacao', '', 'editorial'),
  ('home_ordem', 'manchete,destaques,ultimas,editorias,opiniao,campus', 'layout')
ON DUPLICATE KEY UPDATE chave = chave;

INSERT INTO configuracoes (chave, valor, grupo) VALUES ('schema_versao', '3', 'sistema')
ON DUPLICATE KEY UPDATE valor = '3';
=======
INSERT INTO configuracoes (chave, valor, grupo) VALUES ('schema_versao', '2', 'sistema')
ON DUPLICATE KEY UPDATE valor = '2';
>>>>>>> aaabe057671568eecc531b089d24084a58b15884
