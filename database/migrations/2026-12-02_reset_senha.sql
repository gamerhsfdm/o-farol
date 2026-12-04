-- Migração v5: Redefinição segura de senha e invalidação de sessões antigas
-- Data: 2026-12-02

ALTER TABLE `usuarios`
  ADD COLUMN IF NOT EXISTS `senha_alterada_em` DATETIME NULL AFTER `trocar_senha`;

CREATE TABLE IF NOT EXISTS `senha_resets` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
