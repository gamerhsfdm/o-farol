-- Atualização v7: registro de uso do assistente de IA.
CREATE TABLE IF NOT EXISTS `ai_usage_log` (
  `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
  `usuario_id` INT NULL,
  `tipo_conteudo` VARCHAR(80) NOT NULL,
  `modo` VARCHAR(80) NOT NULL,
  `criado_em` DATETIME NOT NULL,
  UNIQUE KEY `uq_ai_usage` (`usuario_id`, `tipo_conteudo`, `modo`),
  KEY `idx_ai_usage_criado` (`criado_em`),
  CONSTRAINT `fk_ai_usage_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `configuracoes` (`chave`, `valor`, `grupo`) VALUES ('schema_versao', '7', 'sistema')
ON DUPLICATE KEY UPDATE `valor` = VALUES(`valor`);
